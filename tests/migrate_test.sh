#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
runner="$root/migrations/migrate.sh"

mysql() {
    if [ "$#" -ne 4 ] || [ "$1" != "-u" ] || [ "$2" != "test-user" ] || [ "$3" != "-p" ] || [ "$4" != "test-db" ]; then
        echo "MySQL arguments were not forwarded correctly" >&2
        return 1
    fi
    local sql
    sql="$(cat)"
    if [[ "$sql" != *'@onu_dist_unique_exists'*'ALTER TABLE `ACCOUNTS`'*'CREATE TABLE IF NOT EXISTS `OLT_STATUS_CACHE`'* ]]; then
        echo "Migrations were not passed to MySQL in filename order" >&2
        return 1
    fi
    return "${MYSQL_TEST_EXIT:-0}"
}
export -f mysql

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

echo "Migration runner tests passed."
