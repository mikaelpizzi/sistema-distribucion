FROM php:8.3-apache-bookworm

ENV TZ=America/Caracas

# MariaDB server + client + timezone data in a single unified container
RUN apt-get update && apt-get install -y --no-install-recommends \
    mariadb-server \
    mariadb-client \
    tzdata \
    && ln -snf "/usr/share/zoneinfo/$TZ" /etc/localtime \
    && echo "$TZ" > /etc/timezone \
    && rm -rf /var/lib/mysql/* \
    && rm -rf /var/lib/apt/lists/*

# Native PDO and mysqli connectors + required Apache modules
RUN docker-php-ext-install pdo pdo_mysql mysqli && a2enmod rewrite headers

# Production PHP hardening: disable error leakage and PHP version exposure
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "display_errors = Off\ndisplay_startup_errors = Off\nlog_errors = On\nexpose_php = Off\n" > "$PHP_INI_DIR/conf.d/sicm-security.ini"

COPY entrypoint.sh /usr/local/bin/sicm-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/sicm-entrypoint.sh && chmod +x /usr/local/bin/sicm-entrypoint.sh

WORKDIR /var/www/html

ENTRYPOINT ["/usr/local/bin/sicm-entrypoint.sh"]
