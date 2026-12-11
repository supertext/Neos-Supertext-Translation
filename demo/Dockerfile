# Supertext Neos demo: Neos 9.2 + Neos.Demo (EN/DE, plus empty FR and IT) + this package.
# Build context is the repository root:
#   docker build -f demo/Dockerfile -t supertext-neos-demo .
# Needs a MariaDB/MySQL database (DB_* variables) and a volume at /data for uploads.
# See docs/DEVELOPER.md -> Demo.

FROM php:8.5-apache@sha256:256c25149bca6639f538ece3c5dda90684409227dec546b87ca174950569b8f1

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev unzip git \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" intl zip gd pdo_mysql exif \
 && { php -m | grep -q 'Zend OPcache' || docker-php-ext-install opcache; } \
 && a2enmod rewrite headers expires deflate \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    FLOW_CONTEXT=Production \
    FLOW_REWRITEURLS=1

WORKDIR /var/www/neos

# Dependencies first (cached), then this package and the demo package.
COPY demo/composer.json demo/composer.lock ./
COPY demo/DistributionPackages DistributionPackages/
COPY . DistributionPackages/Supertext.NeosTranslation/
# The demo is built from a branch, so Composer would call the package "dev-main" and the demo would report that
# to Plugin Health. Give the copy in the image the newest released version from CHANGELOG.md instead (only here:
# composer.json in the repository has no version, Composer takes it from the Git tag), then let Composer pick it up.
RUN rm -rf DistributionPackages/Supertext.NeosTranslation/demo \
 && version=$(sed -n 's/^## \([0-9][0-9]*\.[0-9][0-9]*\.[0-9][0-9]*\) .*/\1/p' DistributionPackages/Supertext.NeosTranslation/CHANGELOG.md | head -n 1) \
 && test -n "$version" \
 && VERSION="$version" php -r '$f = "DistributionPackages/Supertext.NeosTranslation/composer.json"; $j = json_decode(file_get_contents($f), true, 512, JSON_THROW_ON_ERROR); $j["version"] = getenv("VERSION"); file_put_contents($f, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' \
 && composer install --no-dev --no-interaction --no-progress --optimize-autoloader \
 && composer update supertext/neos-translation --no-dev --no-interaction --no-progress --optimize-autoloader \
 && V="$version" php -r 'require "Packages/Libraries/autoload.php"; $v = Composer\InstalledVersions::getPrettyVersion("supertext/neos-translation"); if ($v !== getenv("V")) { fwrite(STDERR, "supertext/neos-translation is $v, expected " . getenv("V") . "\n"); exit(1); }'

COPY demo/Settings.yaml Configuration/Settings.yaml
COPY demo/apache.conf /etc/apache2/sites-available/000-default.conf
COPY demo/php.ini /usr/local/etc/php/conf.d/neos.ini
COPY demo/entrypoint.sh /usr/local/bin/neos-entrypoint
RUN chmod +x /usr/local/bin/neos-entrypoint

# No VOLUME instruction: Railway rejects it and mounts its own volume at /data.
# Locally: docker run -v neosdemo:/data ...
# nosemgrep: missing-user-entrypoint -- demo image: Apache starts as root to bind the port and runs PHP as www-data
ENTRYPOINT ["neos-entrypoint"]
# nosemgrep: missing-user -- demo image: Apache starts as root to bind the port and runs PHP as www-data
CMD ["apache2-foreground"]
