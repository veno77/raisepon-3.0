#!/usr/bin/env bash
set -euo pipefail
umask 077

usage() {
    echo "Usage: sudo bash uninstall-script/uninstall.sh"
    echo "Disables the installer-managed Raisepon configuration and scheduled jobs."
}

update_service_if_active() {
    local service="$1" action="$2" state
    if ! state="$(systemctl show --property=ActiveState --value "$service")"; then
        echo "Could not determine the state of $service." >&2
        return 1
    fi
    case "$state" in
        active) systemctl "$action" "$service" ;;
        inactive|failed) echo "$service is $state; no service update needed." ;;
        *) echo "Unexpected state for $service: $state" >&2; return 1 ;;
    esac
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
    echo "Run this script as root with sudo." >&2
    exit 1
fi
if [ ! -t 0 ]; then
    echo "An interactive terminal is required." >&2
    exit 1
fi

source /etc/os-release
if [ "${ID:-}" != "debian" ]; then
    echo "This script supports Debian installations." >&2
    exit 1
fi

apache_config=/etc/apache2/conf-available/raisepon-env.conf
apache_enabled=/etc/apache2/conf-enabled/raisepon-env.conf
cron_config=/etc/cron.d/raisepon
rsyslog_config=/etc/rsyslog.d/raisepon.conf
backup_dir=/etc/raisepon-uninstall-backup

echo "This disables Raisepon's Apache configuration and installer-managed cron jobs."
echo "It preserves the database, database user, application files, RRD history and logs."
echo "These configuration files or packages may also be used by other installations."
echo "Other cron entries and web-server access to the application files are not changed."
read -r -p "Continue? [y/N] " confirm
if [[ ! "$confirm" =~ ^[Yy]([Ee][Ss])?$ ]]; then
    echo "Uninstall cancelled."
    exit 0
fi

disable_rsyslog=0
if [ -e "$rsyslog_config" ] || [ -L "$rsyslog_config" ]; then
    echo "The rsyslog configuration may be shared by other applications."
    read -r -p "Disable it and restart rsyslog if active? [y/N] " answer
    if [[ "$answer" =~ ^[Yy]([Ee][Ss])?$ ]]; then
        disable_rsyslog=1
    fi
fi

if [ -L "$cron_config" ] || { [ "$disable_rsyslog" -eq 1 ] && [ -L "$rsyslog_config" ]; }; then
    echo "Refusing to move a symlinked cron or rsyslog configuration." >&2
    exit 1
fi
if { [ -e "$cron_config" ] && [ ! -f "$cron_config" ]; } ||
   { [ "$disable_rsyslog" -eq 1 ] && [ ! -f "$rsyslog_config" ]; }; then
    echo "Expected regular cron and rsyslog configuration files." >&2
    exit 1
fi
if [ -e "$cron_config" ] || [ "$disable_rsyslog" -eq 1 ]; then
    if [ -L "$backup_dir" ] || { [ -e "$backup_dir" ] && [ ! -d "$backup_dir" ]; }; then
        echo "Refusing unsafe backup path: $backup_dir" >&2
        exit 1
    fi
    if [ -d "$backup_dir" ]; then
        if [ "$(stat -c '%u:%a' "$backup_dir")" != "0:700" ]; then
            echo "Backup directory must be owned by root with mode 700: $backup_dir" >&2
            exit 1
        fi
    else
        mkdir -m 700 -- "$backup_dir"
    fi
    if { [ -e "$cron_config" ] && { [ -e "$backup_dir/cron.conf" ] || [ -L "$backup_dir/cron.conf" ]; }; } ||
       { [ "$disable_rsyslog" -eq 1 ] && { [ -e "$backup_dir/rsyslog.conf" ] || [ -L "$backup_dir/rsyslog.conf" ]; }; }; then
        echo "A backup already exists; move it aside before retrying." >&2
        exit 1
    fi
fi

trap 'echo "Uninstall failed. Some configuration may already be disabled; inspect it before retrying." >&2' ERR

if [ -e "$cron_config" ]; then
    mv -n -- "$cron_config" "$backup_dir/cron.conf"
    if [ -e "$cron_config" ]; then
        echo "Could not move cron configuration to the backup directory." >&2
        exit 1
    fi
    echo "Cron configuration saved in $backup_dir/cron.conf."
fi

if [ -e "$apache_enabled" ] || [ -L "$apache_enabled" ]; then
    a2disconf raisepon-env
    apache2ctl configtest
    update_service_if_active apache2 reload
    echo "Apache configuration disabled; $apache_config was retained."
fi

if [ "$disable_rsyslog" -eq 1 ]; then
    mv -n -- "$rsyslog_config" "$backup_dir/rsyslog.conf"
    if [ -e "$rsyslog_config" ]; then
        echo "Could not move rsyslog configuration to the backup directory." >&2
        exit 1
    fi
    update_service_if_active rsyslog restart
    echo "Rsyslog configuration saved in $backup_dir/rsyslog.conf."
fi

echo "Apache configuration and installer-managed cron job steps completed."
echo "The application, RRDs, logs, database and database user were not removed."
echo "Saved configuration contains secrets; keep it protected."
echo "Application files may still be web-accessible; restrict access separately."

read -r -p "Preview removal of installer packages? This can affect other applications. [y/N] " answer
if [[ "$answer" =~ ^[Yy]([Ee][Ss])?$ ]]; then
    packages=(apache2 mariadb-server cron git php libapache2-mod-php php-cli php-mysql php-snmp php-rrd snmp rrdtool rsyslog)
    echo "The following simulation may include shared services and dependent packages:"
    apt-get --simulate remove "${packages[@]}"
    echo "Removing MariaDB can make the preserved database unavailable."
    echo "No automatic purge or autoremove will be performed."
    read -r -p "Type REMOVE SHARED PACKAGES to proceed: " package_confirmation
    if [ "$package_confirmation" = "REMOVE SHARED PACKAGES" ]; then
        apt-get remove "${packages[@]}"
    else
        echo "Packages were left unchanged."
    fi
fi
