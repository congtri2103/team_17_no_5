#!/bin/sh
# So sánh bản ghép trong thư mục tạm, không ghi đè SQL hay truy cập DB.
set -eu
cd "$(dirname "$0")/.."
out=$(mktemp -d)
trap 'rm -f "$out/schema.sql" "$out/seed.sql"; rmdir "$out"' EXIT
php database/tests/assemble.php
php database/assemble.php --b-schema=database/parts/b_organization.sql \
  --a-schema=database/parts/a_accounts.sql --b-seed=database/parts/b_organization_seed.sql \
  --a-seed=database/parts/a_accounts_seed.sql --out-dir="$out"
for file in schema.sql seed.sql; do
  cmp "database/$file" "$out/$file"
  echo "PASS database/$file"
done
