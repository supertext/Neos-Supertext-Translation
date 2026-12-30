# Changelog

## Unreleased

- Removed: support for PHP 8.2 (end of life on 2026-12-31). The package needs PHP 8.3 or later; CI runs the tests on PHP 8.3 to 8.6.
- Changed: demo dependencies refreshed (Guzzle 7.19.2, masterminds/html5 2.15.1).
- Changed: version reports and the ping answer name the plugin by its slug, `neos-supertext-translation`: the GitHub repository name in lower case, the identifier Supertext uses for it everywhere (admin plane, platform-api, Plugin Health). It sent `Neos-Supertext-Translation` before; Plugin Health maps the old name, so the installation keeps its history. Requests to the Supertext API keep their User-Agent.
- Added: tested with PHP 8.6. The demo runs Neos 9.2.2.
- Changed: bundled Supertext SDK 0.7.0 → 0.8.3. Importing a reviewed HTML translation file now accepts a link or image address that is exactly the one in the current source; before, such a segment could be refused as `invalid_markup`. The SDK also brings Supertext's platform API (API v2), which the package doesn't use yet.
- Changed: demo dependencies refreshed (Guzzle 7.19.1, Symfony patch releases); test tooling Playwright 1.66.1, Semgrep 1.190.0.

## 1.1.0 — 2026-11-26

- Added: Indonesian, Romanian, Thai and Vietnamese (`id`, `ro`, `th`, `vi`) can be chosen as Supertext languages, all with formal and informal address (Supertext SDK 0.7.0).
- Changed: version reports go to `https://pluginhealth.supertext.com` (Supertext Plugin Health 0.4.0); the installation guide's network requirements name that address.
- Added: **Send configuration to Supertext** in *Administration → Supertext*: sends Supertext the installed Neos packages (name, version) and the Supertext language of each language, so Supertext support can help better. Nothing is sent while version information is off. All four interface languages. Supertext Plugin Health 0.4.0.
- Changed: the screenshots in the guides show real Supertext translations (the E2E workflow takes them with the live API; version reports still go to the stand-in).

## 1.0.0 — 2026-11-10

First stable release. Every plugin release is now tested end to end against the live Supertext API (`.github/workflows/e2e.yml`).

- Fixed: the demo showed a server error on every page after the update to Neos 9.2 ("The workspace live does not exist"): its start script now runs Neos 9.2's one-time content-graph upgrade on an existing database.
- Fixed: the back-end menu (Neos UI) showed the label ids `Supertext.NeosTranslation:Main:…` instead of *Supertext* for the two Supertext modules; the package now adds its `Main.xlf` to the UI's translations (`Neos.Neos.userInterface.translation.autoInclude`).
- Docs: demo movie in the README (`docs/images/demo.gif`): an editor creates the German version of an English page with *Create and copy* and checks it. Recorded by `Tests/Docs/movie.mjs` (`npm run movie`) against the demo and the stand-in API (now with German samples, `Tests/Docs/sample-de.json`); the MP4 version has an English voice (Piper voice “alba”, CC BY 4.0). Install and configuration movie (MP4, not committed): `Tests/Docs/movie-install.mjs` (`npm run movie:install`).
- Added: the Supertext support form is linked in the README, the user guide and GitHub's "New issue" page.
- Tested on Neos 9.2 (PHP 8.4) next to 9.1. Demo: Neos 9.1.10 → 9.2.0 (Flow 9.2.2, Neos UI and Neos.Demo 9.2.0) on PHP 8.4; the CI *PHPStan* job now runs on PHP 8.4 against it.
- Added: PHP 8.5 in the CI test matrix (the package already allows PHP 8.2 and newer). Demo: Neos SEO 4.3.0 and current Guzzle/Symfony patch releases.

- New: **Translation review** per language (Administration → Supertext → tick *Translation review* in the language's row, or `languages.<value>.review: true` in Settings.yaml): translations into that language go through Supertext's review service (Supertext Localization Review), where customers and Supertext linguists correct them on the website with a Chrome extension; corrections come back into Neos with the next translation, and texts translated before keep their (reviewed) wording. Same API key, billing, languages and messages; other languages keep going directly to Supertext. New setting `reviewUrl` (`SUPERTEXT_REVIEW_URL`; defaults to Supertext's review service, `''` turns review off everywhere). Off for every language after the update. `supertext:check` shows the review service and the languages that use it. All four interface languages.

- New: back-end module **Administration → Supertext** (administrators): one combo box per language of the site (every value of the language dimension, the source language included) with Supertext's languages (*German (Switzerland) (de-CH)*, names in the interface language) and, where the chosen language offers one, the form of address (default, formal, informal). Preselected is Supertext's suggestion (`de` → `de-DE`, `en_US` → `en-US`, `es_ES` → `es`); languages without one (`en_UK`, `en_IE`, `gsw`) show *— choose —* and stop with *has no Supertext language yet* until chosen. Choices are checked against Supertext's list and stored in the persistent cache `Supertext_NeosTranslation_State`; `languages.<value>.code` / `politeness` in Settings.yaml still work and win (shown read-only). In English, German, French and Italian; shows the package version. Nothing to migrate: existing Settings.yaml mappings keep working as they are.
- Changed: the *has no Supertext language yet* message points to Administration → Supertext. Translation files use the same mapping as translations.
- Demo: German, French and Italian are chosen in the module on the first start (`demo:ensurelanguages`); only `en_UK` stays in Settings.yaml.

- New: back-end module **Management → Supertext** for editors (and administrators): *Export for translation* (choose a page, the languages and XLIFF 1.2 or HTML, download the file) and *Import translation* (upload the translated file, optionally *Also import texts whose source changed since the export*, and see a summary per page and language). It works in the editor's own workspace, so imported translations are reviewed and published as usual, and imports run with the editor's permissions. In English, German, French and Italian, following the user's interface language. Access through `Policy.yaml` (granted to `Neos.Neos:Editor`); hide it with `Neos.Neos.modules.management.submodules.supertext.enabled: false`. Uploads up to 10 MB, never stored.

- New: Export for translation (XLIFF 1.2 or HTML) and import of translated files; Supertext SDK 0.5.0. `./flow supertext:export <node> <language>…` writes a page's (or content node's) texts for translation tools, translators or Supertext's web app; `./flow supertext:import <file> [--include-changed]` writes the translations back like a Supertext translation (missing language variants are created first) and prints a summary per language. Nothing is sent to Supertext; files up to 10 MB.
- Changed: Supertext SDK 0.4.0 defaults: a language dimension value without a mapping now uses Supertext's default where one is obvious (`de` → `de-DE`, `fr` → `fr-FR`, `en` → `en-US`, `es_ES` → `es`, `zh_TW` → `zh-Hant`) instead of failing; only values without a default (e.g. `en_UK`, `en_IE`, `gsw`) still need `languages.<value>.code`.
- Changed: version reports, the API key check result and the reachability ping now use Supertext Plugin Health 0.1.0 (bundled in `lib/supertext-plugin-health`); Supertext SDK updated to 0.3.0. No change for sites: settings and stored state stay as they are.
- **Breaking:** no guessed language codes any more. Supertext accepts only its own codes (regional only for German, English, French, Italian and Portuguese, e.g. `de-CH`; bare for the others, e.g. `es`, `nl`); the old default regions (`de` → `de-DE`, `es` → `es-ES`, `zh` → `zh-CN`) were partly rejected by the live API. Every language dimension value now needs to be a Supertext code (`en_US`, `es`) or mapped with `languages.<value>.code` (`de: { code: 'de-CH' }`, `en_UK: { code: 'en-GB' }`); otherwise translating stops before anything is sent, with *The language … has no Supertext language yet. Ask your administrator to map it …*. The same mapping is used for the source language (`de-CH` is sent as `de`).
- New: `supertext:check` lists every language dimension value with its Supertext code (or *not mapped*) and warns about a formal/informal tone set for a target that has none (Supertext answers *Supertext offers no formal or informal tone for this language …*).
- New: setting *Send version information to Supertext* (`versionReports`, on by default; `SUPERTEXT_VERSION_REPORTS=0` turns it off): sends the site URL and the versions of the package, Neos, PHP and the Supertext SDK, whether a key is set and the API key check result to Supertext after an update and when the key changes. No content, no API key, no personal data. See the installation guide.
- New: automatic API key check (Supertext's cost-free `features` call) when the key changed, on `supertext:check` (shown with its time) and after Supertext rejected the key during a translation.
- New: public `GET /supertext/ping` for the Supertext Commando Center (404 while version information is off).
- New: the API key messages (*Supertext rejected the API key*, *No Supertext API key is set*) carry the links to create a Supertext account and generate the key.
- Changed: bundled Supertext SDK 0.2.1 (`lib/supertext-sdk`, API classes now in `Sdk\V1`).
- Changed: the package now talks to Supertext through the official [Supertext SDK for PHP](https://github.com/Supertext/Supertext-API-SDK-and-Guide) instead of its own API client, HTML packer and language code rules. The SDK is bundled in the package (`lib/supertext-sdk`), so there is nothing extra to install. Same behaviour; error messages are the SDK's (e.g. *Supertext rejected the API key*), with new ones for rejected language pairs and incomplete translations.
- Fixed: a target language Supertext doesn't know is now reported as an unsupported language pair naming both languages (was: *not found*).
- Docs: interface languages. The package has no screens of its own; editors use Neos' dialogs, which follow their interface language (English, German, French, Italian and more). CLI output stays English.
- `supertext:check` prints the package version first (e.g. `Supertext Translation for Neos 0.1.0`), read from Composer at runtime.

## 0.1.0 — 2026-10-07

- First version for Neos 9: Supertext AI translation when pages and content are created in another language (Neos UI *Create and copy* / *Create empty*, `supertext:translate`).
- One Supertext request per target language and request; node-type-driven field selection; rich text kept; URL path segments rebuilt from translated titles.
- Per-language Supertext code, formality and opt-out via settings; `SUPERTEXT_API_KEY` / `SUPERTEXT_API_ENDPOINT`; retries on rate limiting.
- `supertext:check` command.
- Demo container (`demo/`): Neos 9.1 + Neos.Demo with French and Italian, accounts from `DEMO_ADMIN_*` / `DEMO_EDITOR_*`.
- Installation, user and developer guides with screenshots generated from the demo (`Tests/Docs/screenshots.mjs`).
- Links to create a Supertext account and generate the API key (Integrations → API, Admin role) in `Settings.yaml`, the missing/invalid-key messages, `supertext:check` and the docs.
