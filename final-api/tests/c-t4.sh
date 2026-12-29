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
php -r 'require $argv[1]; $db=db(); if ($db->query("SELECT COUNT(*) FROM employees")->fetchColumn()!=36 || $db->query("SELECT COUNT(*) FROM leave_requests")->fetchColumn()!=10) exit(1);' "$tmp/app/common/db.php"
echo '<?php return ["host"=>"", "username"=>"", "password"=>""];' > "$tmp/app/common/mail.config.local.php"
if [ "${SMTP_TEST:-}" = 1 ]; then
    echo '<?php return ["host"=>"127.0.0.1","port"=>10255,"encryption"=>"none","allow_insecure_local"=>true,"username"=>"test","password"=>"test","from_email"=>"test@example.org"];' > "$tmp/app/common/mail.config.local.php"
    php /api/tests/c-smtp.php &
fi
export TEST_APP="$tmp"
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 -t "$tmp" > "$tmp/log" 2>&1 &
pid=$!
trap 'kill "$pid"' EXIT
sleep 1
php /api/tests/c-t4.php || { tail -20 "$tmp/log"; exit 1; }
