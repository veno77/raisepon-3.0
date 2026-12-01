#!/usr/bin/env bash
set -euo pipefail
umask 077

usage() {
    echo "Usage: sudo bash install.sh"
    echo "Installs a fresh Raisepon 3.0 deployment on Debian 12 or later."
}

if [ "${1:-}" = "--help" ] && [ "$#" -eq 1 ]; then
    usage
    exit 0
fi
if [ "$#" -ne 0 ]; then
    usage >&2
    exit 2
fi
if [ "$EUID" -ne 0 ]; then
    echo "Run this installer as root with sudo." >&2
    exit 1
fi
if [ ! -t 0 ]; then
    echo "An interactive terminal is required." >&2
    exit 1
fi

source /etc/os-release
debian_version="${VERSION_ID:-0}"
if [ "${ID:-}" != "debian" ] || ! [[ "${debian_version%%.*}" =~ ^[0-9]+$ ]] || [ "${debian_version%%.*}" -lt 12 ]; then
    echo "This installer requires Debian 12 or later." >&2
    exit 1
fi

source_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
target=/var/www/html/raisepon-3.0
apache_config=/etc/apache2/conf-available/raisepon-env.conf
apache_enabled=/etc/apache2/conf-enabled/raisepon-env.conf
cron_config=/etc/cron.d/raisepon
rsyslog_config=/etc/rsyslog.d/raisepon.conf

if [ ! -f "$source_dir/raisepon.sql" ] || [ ! -f "$source_dir/update_rrd.php" ]; then
    echo "Run the installer from a complete Raisepon release." >&2
    exit 1
fi
if [ -e "$target" ] || [ -L "$target" ]; then
    if [ "$(realpath -- "$target")" != "$source_dir" ]; then
        echo "Refusing to overwrite existing deployment: $target" >&2
        exit 1
    fi
fi
for config in "$apache_config" "$apache_enabled" "$cron_config"; do
    if [ -e "$config" ] || [ -L "$config" ]; then
        echo "Refusing to overwrite existing configuration: $config" >&2
        exit 1
    fi
done

echo "This creates a NEW 'raisepon' database and database user on local MariaDB."
echo "Existing databases, users and deployment configuration will not be overwritten."
echo "Check that no other Raisepon jobs are polling or provisioning the same OLTs."
read -r -p "Continue with a fresh installation? [y/N] " confirm
if [[ ! "$confirm" =~ ^[Yy]([Ee][Ss])?$ ]]; then
    echo "Installation cancelled."
    exit 0
fi

read -r -p "Enable the AUTO provisioning job? It can change ONUs on OLTs. [y/N] " auto_answer
enable_auto=0
if [[ "$auto_answer" =~ ^[Yy]([Ee][Ss])?$ ]]; then
    enable_auto=1
fi
read -r -p "Configure optional rsyslog OLT logging? [y/N] " rsyslog_answer
enable_rsyslog=0
if [[ "$rsyslog_answer" =~ ^[Yy]([Ee][Ss])?$ ]]; then
    enable_rsyslog=1
    if [ -e "$rsyslog_config" ] || [ -L "$rsyslog_config" ]; then
        echo "Refusing to overwrite existing configuration: $rsyslog_config" >&2
        exit 1
    fi
fi

read -r -s -p "New Raisepon admin password (at least 8 characters): " admin_password
echo
read -r -s -p "Confirm admin password: " admin_confirm
echo
if [ "${#admin_password}" -lt 8 ] || [ "$admin_password" != "$admin_confirm" ]; then
    echo "Admin passwords must match and contain at least 8 characters." >&2
    exit 1
fi
unset admin_confirm

trap 'echo "Installation failed. Some changes may already be applied; inspect them before retrying." >&2' ERR

apt-get update
packages=(apache2 mariadb-server cron git php libapache2-mod-php php-cli php-mysql php-snmp php-rrd snmp rrdtool)
if [ "$enable_rsyslog" -eq 1 ]; then
    packages+=(rsyslog)
fi
apt-get install -y "${packages[@]}"
php -r 'foreach (array("pdo_mysql", "snmp", "rrd") as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: $ext\n"); exit(1); } }'
systemctl enable --now mariadb

database_exists="$(mysql --protocol=socket -u root -Nse "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'raisepon'")"
user_exists="$(mysql --protocol=socket -u root -Nse "SELECT COUNT(*) FROM mysql.user WHERE User = 'raisepon' AND Host = 'localhost'")"
if [ "$database_exists" != "0" ] || [ "$user_exists" != "0" ]; then
    echo "Refusing to overwrite the existing raisepon database or database user." >&2
    exit 1
fi

db_password="$(php -r 'echo bin2hex(random_bytes(32));')"
jwt_secret="$(php -r 'echo bin2hex(random_bytes(32));')"
admin_hash="$(printf '%s' "$admin_password" | php -r '$hash = password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT); if ($hash === false) { exit(1); } echo $hash;')"
unset admin_password

if [ "$source_dir" != "$target" ]; then
    mkdir -p /var/www/html
    mkdir -m 0755 -- "$target"
    tar -C "$source_dir" --exclude='./.git' --exclude='./rrd' --exclude='./.env' \
        --exclude='./.env.*' --exclude='*.codex-backup' -cf - . | tar -C "$target" -xf -
fi
install -d -m 0755 -o www-data -g www-data "$target/rrd"
install -d -m 0750 -o www-data -g www-data /var/log/raisepon
if ! runuser -u www-data -- test -r "$target/index.php"; then
    echo "Apache cannot read $target/index.php; check deployment permissions." >&2
    exit 1
fi

mysql --protocol=socket -u root <<SQL
CREATE DATABASE \`raisepon\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'raisepon'@'localhost' IDENTIFIED BY '$db_password';
GRANT ALL PRIVILEGES ON \`raisepon\`.* TO 'raisepon'@'localhost';
SQL
{
    cat -- "$target/raisepon.sql"
    cat <<SQL
DELETE FROM BACKUP_EMAIL;
DELETE FROM BACKUP_STATUS;
DELETE FROM HISTORY;
DELETE FROM ONU_DIST;
DELETE FROM ONU_RX_POWER;
DELETE FROM UNI;
DELETE FROM CUSTOMERS;
DELETE FROM PON;
DELETE FROM OLT;
DELETE FROM IP_POOL;
DELETE FROM SERVICES;
DELETE FROM LINE_PROFILE;
DELETE FROM SERVICE_PROFILE;
UPDATE ACCOUNTS SET PASSWORD = '$admin_hash' WHERE USERNAME = 'admin';
DELETE FROM ACCOUNTS WHERE USERNAME = 'visitor';
SQL
} | mysql --protocol=socket -u root raisepon
unset admin_hash
printf '%s' "$db_password" | php -r '
$password = stream_get_contents(STDIN);
$db = new PDO("mysql:host=localhost;dbname=raisepon;charset=utf8mb4", "raisepon", $password, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
if ((int) $db->query("SELECT COUNT(*) FROM ACCOUNTS WHERE USERNAME = \x27admin\x27")->fetchColumn() !== 1) {
    fwrite(STDERR, "Administrator account was not created.\n");
    exit(1);
}
'

set -o noclobber
cat > "$apache_config" <<EOF
SetEnv RASEPON_DB_HOST localhost
SetEnv RASEPON_DB_NAME raisepon
SetEnv RASEPON_DB_USER raisepon
SetEnv RASEPON_DB_PASSWORD $db_password
SetEnv RASEPON_JWT_SECRET $jwt_secret
EOF
chmod 600 "$apache_config"
a2enconf raisepon-env
apache2ctl configtest
systemctl enable --now apache2
systemctl reload apache2

{
    printf '%s\n' 'SHELL=/bin/sh' 'PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin'
    printf '%s\n' 'RASEPON_DB_HOST=localhost' 'RASEPON_DB_NAME=raisepon' 'RASEPON_DB_USER=raisepon'
    printf 'RASEPON_DB_PASSWORD=%s\nRASEPON_JWT_SECRET=%s\n' "$db_password" "$jwt_secret"
    printf '%s\n' '*/15 * * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_rrd.php >> /var/log/raisepon/update_rrd.log 2>&1'
    printf '%s\n' '*/5 * * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_data.php >> /var/log/raisepon/update_data.log 2>&1'
    if [ "$enable_auto" -eq 1 ]; then
        printf '%s\n' '* * * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_auto.php >> /var/log/raisepon/update_auto.log 2>&1'
    fi
    printf '%s\n' '0 2 * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_backup.php >> /var/log/raisepon/update_backup.log 2>&1'
} > "$cron_config"
chmod 600 "$cron_config"
unset db_password jwt_secret
systemctl enable --now cron

if [ "$enable_rsyslog" -eq 1 ]; then
    printf '%s\n' 'local7.*    /var/log/raisepon.log' > "$rsyslog_config"
    chmod 644 "$rsyslog_config"
    systemctl restart rsyslog
fi

echo "Installation complete. Sign in as admin with the password you entered."
if [ "$enable_auto" -eq 0 ]; then
    echo "AUTO provisioning is disabled; add its scheduled job manually if needed."
fi
