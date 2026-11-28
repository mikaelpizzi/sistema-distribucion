FROM php:8.3-apache-bookworm

# Cliente nativo de MariaDB para streaming de respaldos sin saturar memoria en PHP
RUN apt-get update && apt-get install -y --no-install-recommends \
    mariadb-client \
    && rm -rf /var/lib/apt/lists/*

# Conector nativo PDO y mysqli
RUN docker-php-ext-install pdo pdo_mysql mysqli && a2enmod rewrite headers

# Production PHP hardening: disable error leakage and PHP version exposure
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "display_errors = Off\ndisplay_startup_errors = Off\nlog_errors = On\nexpose_php = Off\n" > "$PHP_INI_DIR/conf.d/sicm-security.ini"

WORKDIR /var/www/html