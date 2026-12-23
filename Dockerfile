FROM php:8.2-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY persi_tokokuebahanLotus-main .

RUN mkdir -p /tmp/lotus_sesi && chmod 0700 /tmp/lotus_sesi

EXPOSE 80

CMD ["sh", "-lc", "php php/init.php && exec php -d session.save_path=/tmp/lotus_sesi -S 0.0.0.0:80 -t frontend php/router.php"]
