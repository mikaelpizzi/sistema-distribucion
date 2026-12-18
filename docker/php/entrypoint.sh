#!/bin/bash
set -euo pipefail

mkdir -p /run/mysqld /var/lib/mysql
chown -R mysql:mysql /run/mysqld /var/lib/mysql

start_mariadb() {
    mariadbd --user=mysql --datadir=/var/lib/mysql \
        --skip-networking=0 --bind-address=0.0.0.0 \
        --performance-schema=OFF \
        --innodb-buffer-pool-size=256M \
        --innodb-log-buffer-size=8M \
        --max-connections=30 \
        --skip-log-bin \
        --character-set-server=utf8mb4 \
        --collation-server=utf8mb4_unicode_ci &

    local retries=60
    while ! mariadb-admin ping --silent >/dev/null 2>&1; do
        retries=$((retries - 1))
        if [ "$retries" -le 0 ]; then
            echo "[SICM-ENTRYPOINT] ERROR: MariaDB did not become ready in time." >&2
            exit 1
        fi
        sleep 1
    done
}

if [ ! -d "/var/lib/mysql/mysql" ]; then
    echo "[SICM-ENTRYPOINT] Fresh data directory detected. Initializing MariaDB..."
    mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null

    start_mariadb

    echo "[SICM-ENTRYPOINT] Securing root@localhost and cleaning anonymous accounts..."
    mariadb -u root <<'EOSQL'
ALTER USER 'root'@'localhost' IDENTIFIED BY 'root_secret_admin_2026';
DELETE FROM mysql.user WHERE User='';
DROP DATABASE IF EXISTS test;
DELETE FROM mysql.db WHERE Db='test' OR Db='test\_%';
FLUSH PRIVILEGES;
EOSQL

    if [ -d "/docker-entrypoint-initdb.d" ]; then
        for f in $(ls /docker-entrypoint-initdb.d/*.sql 2>/dev/null | sort); do
            echo "[SICM-ENTRYPOINT] Executing init script: $f"
            mariadb --default-character-set=utf8mb4 -u root -proot_secret_admin_2026 < "$f"
        done
    fi
    echo "[SICM-ENTRYPOINT] MariaDB initialization complete."
else
    echo "[SICM-ENTRYPOINT] Existing MariaDB data directory detected. Starting MariaDB..."
    start_mariadb
fi

echo "[SICM-ENTRYPOINT] Starting Apache HTTP Server..."
exec apache2-foreground
