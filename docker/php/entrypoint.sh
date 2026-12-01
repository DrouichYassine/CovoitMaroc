#!/bin/sh
set -e

if [ -f composer.json ] && [ ! -d vendor ]; then
    composer install --no-interaction --optimize-autoloader
fi

if [ -f bin/console ]; then
    echo "Waiting for MySQL..."
    until php -r '
        $url = getenv("DATABASE_URL") ?: "";
        $parts = parse_url($url);
        if (!$parts || empty($parts["host"])) { exit(1); }
        $host = $parts["host"];
        $port = $parts["port"] ?? 3306;
        $user = $parts["user"] ?? "root";
        $pass = $parts["pass"] ?? "";
        try {
            new PDO("mysql:host=$host;port=$port", $user, $pass);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    '; do
        sleep 2
    done

    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    if [ "${AUTO_SEED_DEMO_DATA:-true}" = "true" ]; then
        USER_COUNT=$(php bin/console dbal:run-sql "SELECT COUNT(*) AS c FROM user" 2>/dev/null | grep -oE '[0-9]+' | tail -n 1 || echo "0")
        if [ "$USER_COUNT" = "0" ] || [ -z "$USER_COUNT" ]; then
            echo "Seeding demo data..."
            php bin/console doctrine:fixtures:load --no-interaction
        fi
    fi

    if [ -f importmap.php ]; then
        php bin/console asset-map:compile || true
    fi
fi

mkdir -p var/cache var/log
chown -R www-data:www-data var

exec "$@"
