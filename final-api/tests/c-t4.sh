#!/bin/sh
# Run in an isolated PHP CLI container with final-api mounted at /api.
set -eu
case "$DB" in hrm17_integrated_test_*) ;; *) exit 1;; esac
tmp=$(mktemp -d)
cp -R /api/app "$tmp/"
cat > "$tmp/app/common/db.php" <<'PHP'
<?php
function db(): PDO {
    return new PDO('mysql:host='.getenv('HRM_TEST_HOST').';port='.getenv('HRM_TEST_PORT').';dbname='.getenv('DB').';charset=utf8mb4',
        getenv('HRM_TEST_USER'),getenv('HRM_TEST_PASSWORD'),[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
PHP
echo '<?php return ["host"=>"", "username"=>"", "password"=>""];' > "$tmp/app/common/mail.config.local.php"
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 -t "$tmp" > "$tmp/log" 2>&1 &
pid=$!
trap 'kill "$pid"' EXIT
sleep 1
php /api/tests/c-t4.php || { tail -20 "$tmp/log"; exit 1; }
