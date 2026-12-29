# Production image of Kasmin: Alpine Linux with Apache + PHP, dependencies and built assets included.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-plugins --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts --no-plugins
# What was read before the update was taken over, when the nightly automation did it (ci.yml, tests/ci/installation.sh).
ARG REVIEWED_VENDOR=
RUN sh tests/ci/installation.sh check vendor "$REVIEWED_VENDOR"

FROM node:24-slim AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
# The admin theme builds on Filament's styles and scans our own admin classes.
COPY app ./app
COPY --from=vendor /app/vendor/filament ./vendor/filament
# Without the tools for checks and tests; the build itself runs code of packages and gets no network.
RUN npm ci --omit=dev --ignore-scripts --no-audit --no-fund
ARG REVIEWED_NODE_MODULES=
COPY tests/ci/installation.sh ./
RUN sh installation.sh check node_modules "$REVIEWED_NODE_MODULES"
RUN --network=none npm run build

FROM alpine:3.24
# Small image: Alpine Linux with its PHP 8.5 packages and Apache (mod_php); bash and vim for maintenance.
# apk upgrade pulls all security fixes at build time; --no-cache keeps no package index in the image.
RUN apk upgrade --no-cache \
 && apk add --no-cache bash vim ca-certificates tzdata apache2 apache2-ssl openssl uacme php85-apache2 \
    php85 php85-pdo_mysql php85-pdo_sqlite php85-intl php85-zip php85-gd php85-bcmath php85-mbstring \
    php85-xml php85-dom php85-xmlreader php85-xmlwriter php85-simplexml php85-tokenizer php85-fileinfo php85-curl php85-openssl \
    php85-session php85-ctype php85-iconv php85-phar php85-sodium \
 && ln -sf /usr/bin/php85 /usr/bin/php \
 && php -r 'exit(function_exists("sodium_crypto_sign_verify_detached") ? 0 : 1);' \
 && mkdir -p /var/www/html /run/apache2 \
 && sed -ri -e 's#^DocumentRoot .*#DocumentRoot "/var/www/html/public"#' \
            -e 's#^<Directory "/var/www/localhost/htdocs">#<Directory "/var/www/html/public">#' \
            -e 's#AllowOverride None#AllowOverride All#' \
            -e 's#^\#(LoadModule rewrite_module .*)#\1#' \
            -e 's#^ErrorLog .*#ErrorLog /dev/stderr#' -e 's#CustomLog .* combined#CustomLog /dev/stdout combined#' \
            -e 's#^User apache#User www-data#' -e 's#^Group apache#Group www-data#' \
            -e 's#^\#ServerName .*#ServerName localhost#' /etc/apache2/httpd.conf \
 && rm -f /etc/apache2/conf.d/ssl.conf && echo 'LoadModule ssl_module modules/mod_ssl.so' > /etc/apache2/conf.d/00-ssl.conf \
 && (addgroup -S www-data 2>/dev/null || true) && (adduser -S -G www-data -H -s /sbin/nologin www-data 2>/dev/null || true) \
 && cp /etc/php85/php.ini /etc/php85/php.ini.orig
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
# JavaScript, styles and fonts of the admin interface (created by a Composer script that the build skips) and the
# description of the REST API (public/api/openapi.json, read from the code and an empty database).
RUN --network=none php artisan package:discover --ansi && php artisan filament:assets \
 && test -s public/js/filament/filament/app.js -a -s public/js/filament/support/support.js \
 && touch /tmp/spec.sqlite && export DB_CONNECTION=sqlite DB_DATABASE=/tmp/spec.sqlite \
 && php artisan migrate --force -q && php -d memory_limit=512M artisan scramble:export && test -s public/api/openapi.json && rm /tmp/spec.sqlite \
 && chown -R www-data:www-data storage bootstrap/cache
ARG KASMIN_VERSION=dev
ENV KASMIN_VERSION=${KASMIN_VERSION} \
    KASMIN_RUNTIME=docker
LABEL org.opencontainers.image.source="https://github.com/kasmin-org/kasmin" \
      org.opencontainers.image.licenses="AGPL-3.0-only" \
      org.opencontainers.image.title="Kasmin"
COPY docker/prod/entrypoint.sh /usr/local/bin/kasmin-entrypoint
COPY docker/prod/kasmin.sh /usr/local/bin/kasmin
COPY docker/prod/tls.sh docker/prod/env.sh docker/prod/acme-hook.sh /usr/local/lib/kasmin/
RUN chmod 755 /usr/local/bin/kasmin-entrypoint /usr/local/bin/kasmin /usr/local/lib/kasmin/acme-hook.sh && mkdir -p /var/lib/kasmin && chmod 755 /var/lib/kasmin
# storage: uploads, keys, backups; /var/lib/kasmin: certificates.
VOLUME ["/var/www/html/storage", "/var/lib/kasmin"]
EXPOSE 80 443
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s CMD wget -q -O /dev/null http://127.0.0.1:8081/up || exit 1
ENTRYPOINT ["kasmin-entrypoint"]
CMD ["serve"]
