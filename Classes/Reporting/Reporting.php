<?php

declare(strict_types=1);

namespace Supertext\NeosTranslation\Reporting;

use Supertext\NeosTranslation\PluginHealth\CallableKeyChecker;
use Supertext\NeosTranslation\PluginHealth\InstallationReporter;
use Supertext\NeosTranslation\PluginHealth\KeyCheck;
use Supertext\NeosTranslation\PluginHealth\PingResponse;
use Supertext\NeosTranslation\PluginHealth\ReporterResult;
use Supertext\NeosTranslation\PluginHealth\ReporterState;
use Supertext\NeosTranslation\Sdk\Http\HttpTransport;
use Supertext\NeosTranslation\Sdk\Supertext;
use Supertext\NeosTranslation\Sdk\V1\Client;
use Supertext\NeosTranslation\Sdk\V1\Protocol;

/**
 * Version reports to the Supertext Commando Center, the automatic API key check and the
 * callback ping (PluginHealth-Supertext-Translation → docs/DEVELOPER.md → Report
 * protocol). The protocol is Supertext Plugin Health's InstallationReporter (bundled in
 * lib/supertext-plugin-health), the key check is the SDK's Client::checkApiKey(); this class
 * only gives them what Neos knows and keeps the state in a StateStorage. Plain PHP (no Flow), so it is unit-tested
 * on its own; Flow wires it up in ReportingService.
 *
 * Neos keeps the API key in Settings.yaml or the environment, so there is no "settings
 * saved": the key is checked when it changed (fingerprint), by supertext:check and after a
 * 401/403 from Supertext. Nothing here ever throws.
 */
final class Reporting
{
    /** The GitHub repository name; the center reads the latest release from it. */
    public const PLUGIN_NAME = 'Neos-Supertext-Translation';
    /** The plugin's slug for Supertext Plugin Health: its GitHub repository name in lower case (integrations-demo-assets → DEMOS.md). */
    public const PLUGIN_SLUG = 'neos-supertext-translation';
    public const SYSTEM_NAME = 'Neos';
    /** Path of the ping route below the site URL (PingMiddleware). */
    public const PING_PATH = 'supertext/ping';

    public const ACTION_ON_REQUEST = 'onRequest';
    public const ACTION_AUTHENTICATION_FAILED = 'authenticationFailed';
    public const ACTION_TEST_CONNECTION = 'testConnection';

    private const STATE_KEY = 'reporter';
    private const SITE_URL_KEY = 'siteUrl';

    /**
     * @param bool                     $enabled       InstallationReporter::reportsEnabled() of the setting
     * @param string                   $pluginVersion from Composer (PackageVersion)
     * @param string|null              $systemVersion the installed neos/neos version
     * @param (callable(): float)|null $now           for tests
     * @param (callable(float): void)|null $sleep     for tests (the key check's 429 retries)
     * @param HttpTransport|null       $transport     the SDK's HTTP transport, for the key check and the reports
     */
    public function __construct(
        private readonly StateStorage $storage,
        public readonly bool $enabled,
        private readonly string $pluginVersion,
        private readonly ?string $systemVersion,
        private readonly string $apiBaseUrl = Protocol::LIVE_BASE_URL,
        private readonly ?HttpTransport $transport = null,
        private readonly ?string $reportUrl = null,
        private $now = null,
        private $sleep = null,
        private readonly ?\Closure $onError = null,
    ) {
    }

    /** An absolute http(s) URL reduced to scheme, host, port and path, without trailing slash; else null. */
    public static function normalizeSiteUrl(?string $url): ?string
    {
        $url = trim((string)$url);
        if (preg_match('#^https?://[^/\s?\#]+#i', $url) !== 1) {
            return null;
        }
        $url = (string)preg_replace('/[?#].*$/s', '', $url);
        return rtrim($url, '/');
    }

    public static function callbackUrl(string $siteUrl): string
    {
        return rtrim($siteUrl, '/') . '/' . self::PING_PATH;
    }

    /** Whether a request path is the ping route (also below a base path, e.g. /cms/supertext/ping). */
    public static function isPingPath(string $path): bool
    {
        $path = rtrim($path, '/');
        return $path === '/' . self::PING_PATH || str_ends_with($path, '/' . self::PING_PATH);
    }

    /** The ping route's answer (status, headers and body exactly as Plugin Health returns them). */
    public static function ping(mixed $challenge, bool $enabled): PingResponse
    {
        return InstallationReporter::pingResponse(is_string($challenge) ? $challenge : null, self::PLUGIN_SLUG, $enabled);
    }

    /** Remembers the site URL seen on a back-end request, for CLI runs that have no request. */
    public function rememberSiteUrl(?string $url): void
    {
        $url = self::normalizeSiteUrl($url);
        if ($url === null) {
            return;
        }
        try {
            if ($this->storage->get(self::SITE_URL_KEY) !== $url) {
                $this->storage->set(self::SITE_URL_KEY, $url);
            }
        } catch (\Throwable $e) {
            $this->failed('storing the site URL', $e);
        }
    }

    /** The configured site URL, else the one remembered from the last back-end request, else null. */
    public function siteUrl(?string $configured = null): ?string
    {
        $url = self::normalizeSiteUrl($configured);
        if ($url !== null) {
            return $url;
        }
        try {
            return self::normalizeSiteUrl($this->storage->get(self::SITE_URL_KEY));
        } catch (\Throwable $e) {
            $this->failed('reading the site URL', $e);
            return null;
        }
    }

    /**
     * Without a site URL, reports are impossible: the reporter only checks the key.
     *
     * @param (callable(): list<array{code: string, supertext: ?string}>)|null $languages the language mapping (sendConfiguration only)
     */
    public function reporter(?string $siteUrl, ?bool $enabled = null, ?callable $languages = null): InstallationReporter
    {
        $siteUrl = self::normalizeSiteUrl($siteUrl);
        return new InstallationReporter(
            enabled: ($enabled ?? $this->enabled) && $siteUrl !== null,
            siteUrl: $siteUrl ?? '',
            pluginName: self::PLUGIN_SLUG,
            pluginVersion: $this->pluginVersion,
            systemName: self::SYSTEM_NAME,
            keyChecker: new CallableKeyChecker(
                fn (#[\SensitiveParameter] string $key) => $this->client($key)->checkApiKey(),
                [Protocol::class, 'apiKeyFingerprint'],
            ),
            systemVersion: $this->systemVersion,
            sdkVersion: Supertext::SDK_VERSION,
            callbackUrl: $siteUrl !== null && $this->enabled ? self::callbackUrl($siteUrl) : null,
            reportUrl: $this->reportUrl,
            transport: $this->transport !== null ? new PluginHealthTransport($this->transport) : null,
            now: $this->now,
            languages: $languages,
        );
    }

    /**
     * "Send configuration to Supertext": one `extensions` report with the installed packages and the
     * language mapping, sent now (also within the hour after a failed report). Nothing with reports
     * off or without a site URL. Never throws.
     *
     * @param list<array{name: string, version?: ?string, active?: ?bool, type?: ?string}> $extensions
     * @param list<array{code: string, supertext: ?string}>                                $languages
     */
    public function sendConfiguration(?string $siteUrl, array $extensions, array $languages): ?ReporterResult
    {
        try {
            $result = $this->reporter($siteUrl, null, static fn (): array => $languages)->sendExtensions($this->loadState(), $extensions);
            $this->saveState($result->state);
            return $result;
        } catch (\Throwable $e) {
            $this->failed('sending the configuration', $e);
            return null;
        }
    }

    /** The SDK client for the key check (same endpoint, transport and User-Agent as before). */
    private function client(#[\SensitiveParameter] string $apiKey): Client
    {
        return new Client(
            $apiKey,
            baseUrl: $this->apiBaseUrl,
            userAgent: self::PLUGIN_NAME . '/' . $this->pluginVersion,
            transport: $this->transport,
            sleep: $this->sleep,
            now: $this->now,
        );
    }

    /** Runs one reporter action with the stored state and stores the result. Never throws. */
    public function run(string $action, #[\SensitiveParameter] string $apiKey, ?string $siteUrl, int $httpStatus = 401): ?ReporterResult
    {
        try {
            $reporter = $this->reporter($siteUrl);
            $state = $this->loadState();
            $result = match ($action) {
                self::ACTION_AUTHENTICATION_FAILED => $reporter->authenticationFailed($state, $apiKey, $httpStatus),
                self::ACTION_TEST_CONNECTION => $reporter->testConnection($state, $apiKey),
                default => $reporter->onRequest($state, $apiKey),
            };
            $this->saveState($result->state);
            return $result;
        } catch (\Throwable $e) {
            $this->failed('version report', $e);
            return null;
        }
    }

    /**
     * For supertext:check: checks the key now, then sends a `check` report (when reports are
     * on and the site URL is known). Never throws.
     *
     * @return array{check: KeyCheck, report: ReporterResult|null}
     */
    public function checkAndReport(#[\SensitiveParameter] string $apiKey, ?string $siteUrl): array
    {
        try {
            $state = $this->loadState();
            // The check alone: the `check` report below carries its result.
            $checked = $this->reporter($siteUrl, false)->testConnection($state, $apiKey);
            $check = $checked->check ?? new KeyCheck(KeyCheck::ERROR, KeyCheck::timestamp(microtime(true)));
            $report = null;
            $state = $checked->state;
            if ($this->enabled && self::normalizeSiteUrl($siteUrl) !== null) {
                $report = $this->reporter($siteUrl)->reportCheck($state);
                $state = $report->state;
            }
            $this->saveState($state);
            return ['check' => $check, 'report' => $report];
        } catch (\Throwable $e) {
            $this->failed('key check', $e);
            return ['check' => new KeyCheck(KeyCheck::ERROR, KeyCheck::timestamp(microtime(true))), 'report' => null];
        }
    }

    /** The latest stored key check, or null. */
    public function lastCheck(): ?KeyCheck
    {
        try {
            return $this->loadState()->keyCheck;
        } catch (\Throwable) {
            return null;
        }
    }

    private function loadState(): ReporterState
    {
        try {
            return ReporterState::from($this->storage->get(self::STATE_KEY));
        } catch (\Throwable $e) {
            $this->failed('reading the reporter state', $e);
            return ReporterState::empty();
        }
    }

    private function saveState(ReporterState $state): void
    {
        try {
            $this->storage->set(self::STATE_KEY, (string)json_encode($state, JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            $this->failed('storing the reporter state', $e);
        }
    }

    private function failed(string $what, \Throwable $e): void
    {
        if ($this->onError !== null) {
            try {
                ($this->onError)(sprintf('Supertext: %s skipped: %s', $what, $e->getMessage()));
            } catch (\Throwable) {
            }
        }
    }
}
