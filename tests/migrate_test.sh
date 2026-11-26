#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
runner="$root/migrations/migrate.sh"
tmpdir="$(mktemp -d)"
trap 'rm -f -- "$tmpdir/mysql"; rmdir -- "$tmpdir"' EXIT

cat > "$tmpdir/mysql" <<'EOF'
#!/bin/sh
if [ "$#" -ne 4 ] || [ "$1" != "-u" ] || [ "$2" != "test-user" ] || [ "$3" != "-p" ] || [ "$4" != "test-db" ]; then
    echo "MySQL arguments were not forwarded correctly" >&2
    exit 1
fi
sql="$(cat)"
case "$sql" in
    *'@onu_dist_unique_exists'*'ALTER TABLE `ACCOUNTS`'*'CREATE TABLE IF NOT EXISTS `OLT_STATUS_CACHE`'*) ;;
    *) echo "Migrations were not passed to MySQL in filename order" >&2; exit 1 ;;
esac
exit "${MYSQL_TEST_EXIT:-0}"
EOF
chmod +x "$tmpdir/mysql"
export PATH="$tmpdir:$PATH"

output="$(bash "$runner" -u test-user -p test-db 2>&1)"
[[ "$output" == *"Migrations completed successfully."* ]]

export MYSQL_TEST_EXIT=7
if output="$(bash "$runner" -u test-user -p test-db 2>&1)"; then
    echo "Runner reported success when MySQL failed" >&2
    exit 1
fi
[[ "$output" != *"Migrations completed successfully."* ]]

if output="$(bash "$runner" 2>&1)"; then
    echo "Runner accepted a missing database argument" >&2
    exit 1
fi
[[ "$output" == *"Usage:"* ]]

unset MYSQL_TEST_EXIT
output="$(sh "$runner" -u test-user -p test-db 2>&1)"
[[ "$output" == *"Migrations completed successfully."* ]]

if command -v dash >/dev/null 2>&1; then
    dash_path="$(command -v dash)"
    output="$("$dash_path" "$runner" -u test-user -p test-db 2>&1)"
    [[ "$output" == *"Migrations completed successfully."* ]]
    if output="$(MYSQL_TEST_EXIT=7 "$dash_path" "$runner" -u test-user -p test-db 2>&1)"; then
        echo "Runner reported success when MySQL failed under sh" >&2
        exit 1
    fi
    [[ "$output" != *"Migrations completed successfully."* ]]
    if output="$(PATH="$tmpdir" "$dash_path" "$runner" -u test-user -p test-db 2>&1)"; then
        echo "Runner accepted a missing Bash executable" >&2
        exit 1
    fi
    [[ "$output" == *"bash is required"* ]]
fi

echo "Migration runner tests passed."
