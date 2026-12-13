# Image untuk Railway: PHP 8.3 + driver PostgreSQL (Supabase).
FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql pgsql \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY . .
RUN mkdir -p storage/uploads

# Server bawaan PHP dengan beberapa worker; server.php menolak akses ke config/, database/, app/.
ENV PHP_CLI_SERVER_WORKERS=4
# Railway memberi PORT saat container berjalan (bukan saat build).
CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} -t /app /app/server.php"]
