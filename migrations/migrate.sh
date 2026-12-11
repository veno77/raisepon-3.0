#!/usr/bin/env bash
if [ -z "${BASH_VERSION:-}" ]; then
    if ! command -v bash >/dev/null 2>&1; then
        echo "Error: bash is required to run migrations." >&2
        exit 1
    fi
    exec bash "$0" "$@"
fi

set -euo pipefail

if [ "$#" -eq 0 ]; then
    echo "Usage: bash migrate.sh MYSQL_OPTIONS DATABASE" >&2
    echo "Example: bash migrate.sh -u raisepon -p raisepon" >&2
    exit 2
fi

if ! command -v mysql >/dev/null 2>&1; then
    echo "Error: mysql client not found." >&2
    exit 1
fi

script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
export LC_ALL=C
shopt -s nullglob
migrations=("$script_dir"/*.sql)
if [ "${#migrations[@]}" -eq 0 ]; then
    echo "Error: no SQL migrations found in $script_dir." >&2
    exit 1
fi

sql_file="$(mktemp "${TMPDIR:-/tmp}/raisepon-migrations.XXXXXX.sql")"
trap 'rm -f "$sql_file"' EXIT

for migration in "${migrations[@]}"; do
    echo "Loading $(basename -- "$migration")" >&2
    cat -- "$migration" >> "$sql_file"
    printf '\n' >> "$sql_file"
done

echo "All migrations loaded; connecting to MySQL." >&2
mysql "$@" < "$sql_file"

echo "Migrations completed successfully."
