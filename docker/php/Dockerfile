# Development image for Visilumo (PHP 8.4 CLI + Composer).
# Used by the app, queue and scheduler services in compose.yaml. Not a production image.
FROM php:8.4-cli

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip default-mysql-client \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_mysql intl bcmath mbstring zip gd pcntl exif opcache

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-visilumo.ini
COPY docker/php/entrypoint.sh /usr/local/bin/visilumo-entrypoint
RUN chmod +x /usr/local/bin/visilumo-entrypoint

# Run as a normal user whose id matches yours, so files created in the
# mounted project folder (vendor/, storage/ logs) are owned by you.
ARG UID=1000
ARG GID=1000
RUN groupadd --force --gid "${GID}" visilumo \
    && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash visilumo
USER visilumo

WORKDIR /var/www/html
ENTRYPOINT ["visilumo-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
