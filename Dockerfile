FROM dunglas/frankenphp:1-php8.4-alpine

WORKDIR /app
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && install-php-extensions pdo_mysql mbstring \
    && php -r 'exit(extension_loaded("pdo_mysql") && extension_loaded("mbstring") ? 0 : 1);'

COPY persi_tokokuebahanLotus-main/Caddyfile /etc/caddy/Caddyfile
COPY persi_tokokuebahanLotus-main/php/ /app/php/
COPY persi_tokokuebahanLotus-main/frontend/css/ /app/frontend/css/
COPY persi_tokokuebahanLotus-main/frontend/index.php /app/frontend/index.php

ENV PORT=80 LOTUS_CLOUD=1
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
