# Raisepon 3.0

Self-hosted PHP/MySQL subscriber management for supported RAISECOM GPON, GEPON, and XGSPON OLTs and ONUs.

Raisepon 3.0 builds on Raisepon 2.0. Its modernization was developed with GitHub Copilot assistance using a vibe-coding workflow.

The web interface uses PHP-rendered pages, Bootstrap, and jQuery. The JSON API uses PHP-JWT.

## Contents

- [Requirements](#requirements)
- [Install on Debian](#install-on-debian)
- [Configure Apache](#configure-apache)
- [Configure scheduled jobs](#configure-scheduled-jobs)
- [Upgrade an existing database](#upgrade-an-existing-database)
- [Uninstall](#uninstall)
- [First login](#first-login)
- [Usage](#usage)
- [License](#license)

## Requirements

| Component | Minimum |
| --- | --- |
| Debian | 12 |
| Apache | 2.4 |
| PHP | 8.0 with PDO MySQL, SNMP, and RRD extensions |
| MySQL | 5.7 |
| MariaDB | 10.3 |
| Network polling | Net-SNMP tools and PHP SNMP extension |
| Graphing | RRDTool and PHP RRD extension |

The versioned Debian packages below provide these requirements.

## Install on Debian

For a fresh local installation on Debian 12 or later, run from a complete release:

```sh
sudo bash install.sh
```

The installer refuses existing `raisepon` databases, database users and deployment
configuration. It generates database and JWT secrets, prompts for a new admin
password, removes the seeded visitor account and example deployment data, and
asks before enabling AUTO provisioning or optional rsyslog configuration. It installs to
`/var/www/html/raisepon-3.0`. Review existing Raisepon scheduled jobs before
installing; concurrent jobs can conflict. For an existing database, follow
[Upgrade an existing database](#upgrade-an-existing-database) instead.

Alternatively, install manually:

Install Apache, MariaDB, PHP, the required extensions, and polling tools:

```sh
sudo apt update
sudo apt install apache2 mariadb-server git \
  php libapache2-mod-php php-cli php-mysql php-snmp php-rrd \
  snmp rrdtool
```

Check that PHP and its extensions are available:

```sh
php -v
php -m | grep -Ei 'pdo_mysql|snmp|rrd'
apache2 -v
mariadb --version
snmpget --version
rrdtool --version
```

Place the release in `/var/www/html/raisepon-3.0` or replace that path in the examples below. Create the RRD directory and grant the Apache user write access:

```sh
sudo mkdir -p /var/www/html/raisepon-3.0/rrd
sudo chown www-data:www-data /var/www/html/raisepon-3.0/rrd
```

Create the database and a dedicated database user. Replace the example password locally; do not commit it or share it in chat:

```sql
CREATE DATABASE raisepon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'raisepon'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_PASSWORD';
GRANT ALL PRIVILEGES ON raisepon.* TO 'raisepon'@'localhost';
FLUSH PRIVILEGES;
```

Run those statements in the MariaDB prompt, then import the schema and seed data:

```sh
mysql -u raisepon -p raisepon < /var/www/html/raisepon-3.0/raisepon.sql
```

## Configure Apache

The application reads configuration from environment variables. Required variables:

- `RASEPON_DB_USER`
- `RASEPON_DB_PASSWORD`
- `RASEPON_JWT_SECRET` (at least 32 characters)

Optional variables and defaults:

| Variable | Default |
| --- | --- |
| `RASEPON_DB_HOST` | `localhost` |
| `RASEPON_DB_NAME` | `raisepon` |
| `RASEPON_JWT_ISSUER` | `Raisepon` |
| `RASEPON_JWT_AUDIENCE` | `Raisepon` |

Generate a JWT secret locally:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Create `/etc/apache2/conf-available/raisepon-env.conf` with deployment-specific values:

```apache
SetEnv RASEPON_DB_HOST localhost
SetEnv RASEPON_DB_NAME raisepon
SetEnv RASEPON_DB_USER raisepon
SetEnv RASEPON_DB_PASSWORD REPLACE_WITH_YOUR_DATABASE_PASSWORD
SetEnv RASEPON_JWT_SECRET REPLACE_WITH_YOUR_RANDOM_SECRET
```

Enable the Apache configuration:

```sh
sudo a2enconf raisepon-env
sudo systemctl reload apache2
```

Keep configuration containing real secrets outside the repository and web root.

## Configure scheduled jobs

Cron does not inherit Apache's `SetEnv` values. Create `/etc/cron.d/raisepon` and put the same environment variables at the top. Cron files use `NAME=value` lines without `export`; each job line includes the run-as user (`www-data`).

Create the log directory:

```sh
sudo install -d -o www-data -g www-data -m 0750 /var/log/raisepon
```

Example `/etc/cron.d/raisepon`:

```cron
SHELL=/bin/sh
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
RASEPON_DB_HOST=localhost
RASEPON_DB_NAME=raisepon
RASEPON_DB_USER=raisepon
RASEPON_DB_PASSWORD=REPLACE_WITH_YOUR_DATABASE_PASSWORD
RASEPON_JWT_SECRET=REPLACE_WITH_YOUR_RANDOM_SECRET

*/15 * * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_rrd.php >> /var/log/raisepon/update_rrd.log 2>&1
*/5 * * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_data.php >> /var/log/raisepon/update_data.log 2>&1
* * * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_auto.php >> /var/log/raisepon/update_auto.log 2>&1
0 2 * * * www-data cd /var/www/html/raisepon-3.0 && /usr/bin/php -f update_backup.php >> /var/log/raisepon/update_backup.log 2>&1
```

Protect the cron file:

```sh
sudo chown root:root /etc/cron.d/raisepon
sudo chmod 600 /etc/cron.d/raisepon
```

Cron reloads `/etc/cron.d` automatically. Check job output in `/var/log/raisepon/` and scheduler messages with `sudo journalctl -u cron`. `update_rrd.php` refreshes OLT/ONU status and optical-power caches; status remains unknown until its first successful poll.
Poller messages include timestamps with the PHP-configured timezone offset.
`update_data.php` synchronizes ONUs configured on the OLT with Raisepon.
`update_auto.php` logs scan, mapping, and provisioning failures and exits nonzero
if any occur. An unreachable OLT cannot be scanned; check its SNMP connectivity
and community. Failed `NOT_PAID` entries remain queued; XGS-PON disable requests
remain queued because the configured state OID cannot safely disable them.
Disabled XGS-PON ONUs are not provisioned automatically because their disabled
state cannot be restored safely with that OID. Same-location repairs require a
successful nonempty OLT inventory scan and the OLT to report the saved ONU ID
as its next free ID.
After a provisioning error, reconcile the OLT and database before retrying,
as an ONU or its database assignment may have been partially changed.
Illegal ONU login times that are unavailable or zero-filled are shown as `N/A`;
the automatic job does not request login times.
For XGS-PON, an empty illegal-ONU column is confirmed with SNMP GETNEXT before
being treated as empty; GPON and EPON table misses are treated as empty without
confirmation. Failed or ambiguous verification is still logged.

If an OLT has three SNMP requests with no response in one `update_rrd.php` run,
the poller skips that OLT's remaining ONU reads for the run and continues OLT
and PON graph collection. This bounds poll duration when an OLT is timing out.
The skipped ONUs are retried once after a cool-down (`RASEPON_ONU_RETRY_DELAY`,
default 30 seconds) if the run is still within `RASEPON_ONU_RETRY_BUDGET`
(default 600 seconds); otherwise they stay unpolled until the next run.

ONU status is read with one SNMP walk per OLT and PON type per run rather than one
GET per ONU. An ONU missing from the walk (or a failed walk) falls back to a single
GET. Only ONUs reported online are polled for optical power and Ethernet counters.
For non-HGU ONUs, aggregate traffic is calculated from all valid UNI-port
octet counters. The device/IF-MIB aggregate is retained as a fallback when the
UNI-port set is unavailable or incomplete.

To diagnose aggregate ONU traffic counters, run the poller with
`RASEPON_DEBUG_ONU_TRAFFIC=1`. The log includes the requested OID/value pair,
PON type, raw PHP value type, and the exact RRD update string. Optionally set
`RASEPON_DEBUG_ONU_SN` to one serial number to limit output:

```sh
sudo -u www-data \
  RASEPON_DEBUG_ONU_TRAFFIC=1 RASEPON_DEBUG_ONU_SN=RCMG12345678 \
  php -f /var/www/html/raisepon-3.0/update_rrd.php
```

For an ONU that does not reach the aggregate counters, the same mode
also logs the configured slot/port/ONU, expected SNMP index, status walk indexes,
and fallback status result.

`update_rrd.php` starts one worker process per OLT IP to poll that OLT's ONUs, so
OLTs are polled in parallel while each OLT is only ever polled by one process. The
main process handles OLT/PON graphs meanwhile, waits for the workers, and holds the
poll lock until they finish. Set `RASEPON_POLL_PARALLEL=0` to poll sequentially.
SNMP request timeout is `RASEPON_SNMP_TIMEOUT_MS` (default 3000, 2 retries). The
retry budget above applies per worker.

The OLT graphs include configured XGS-PON ports. `update_rrd.php` collects their
IF-MIB traffic and packet counters using the PON interface index. RRD rate graphs
need at least two successful polls before traffic appears; unsupported or failed
counter reads are logged rather than recorded as zero.

Administrators can populate missing PON rows from the **PON Configuration**
page with **Discover PON ports**. Discovery is limited to OLTs that are not
cached as offline and only creates ports approved by the preview form. Existing
ports are never changed or deleted. A slot reuses its existing card model; a
new slot requires an explicit model choice when SNMP cannot identify a unique
card capacity. Apply `migrations/2026_pon_location_unique.sql` before using
this workflow to reject duplicate OLT/slot/port rows concurrently.

For XGS-PON OLTs, temperature polling discovers and graphs all available sensors.
The OLT summary uses the `Environment` sensor when exactly one exists; otherwise
the summary temperature is unavailable and the poller logs the ambiguity.
Existing temperature RRDs are tuned in place to accept temperatures outside
0–100°C, preserving their history. New sensors accumulate their own history
after polling starts.

To receive OLT logs with rsyslog, create `/etc/rsyslog.d/raisepon.conf`:

```text
local7.*    /var/log/raisepon.log
```

Then restart rsyslog:

```sh
sudo systemctl restart rsyslog
```

Administrators can generate and download a complete database SQL dump from the
**Backups** page. The dump is created on demand with `mysqldump`, streamed to the
browser, and then deleted from the server. The database password is passed via
`MYSQL_PWD` rather than command-line arguments. The web server account must be
able to execute `/usr/local/bin/mysqldump` or `/usr/bin/mysqldump` and must have
the database privileges required for a dump.

## Upgrade an existing database

Back up the database and stop polling before upgrading. Check for duplicate
distance records:

```sql
SELECT CUSTOMERS_ID, COUNT(*) AS records, MAX(ID) AS latest_id
FROM ONU_DIST
GROUP BY CUSTOMERS_ID
HAVING COUNT(*) > 1;
```

Resolve any duplicates before running the distance migration. The application
uses the row with the greatest `ID` as the latest distance; the migration will
fail rather than delete existing rows.

Run all SQL migrations before enabling the updated code. Use the same database
host and name configured for the web application (`RASEPON_DB_HOST` and
`RASEPON_DB_NAME`). Replace `DB_HOST`, `DB_USER`, and `DB_NAME` below with the
appropriate values; `DB_USER` must have permission to change the schema.

```sh
bash /var/www/html/raisepon-3.0/migrations/migrate.sh -h DB_HOST -u DB_USER -p DB_NAME
```

The runner passes its arguments to `mysql` and applies the SQL files in filename
order. It requires Bash, including when invoked with `sh`. Use `-p` to prompt
for the password; do not pass `--force`. If a migration
fails, the runner stops, but earlier schema changes may already be applied.
Resolve the error before rerunning it.

## Uninstall

To disable the installer-managed configuration and jobs on Debian:

```sh
sudo bash /var/www/html/raisepon-3.0/uninstall-script/uninstall.sh
```

The script preserves the database, database user, application files, RRDs and
logs. It retains Apache configuration and saves the cron configuration under
`/etc/raisepon-uninstall-backup/` with restricted access. Optional rsyslog
configuration and shared system package removal require separate confirmation.
Review the package simulation carefully. Other cron entries are not removed,
and application files may remain accessible through the web server.

### Optional: remove the database

**This permanently deletes the database and all its data.** Raisepon 2.0 and
3.0 may share it; do not remove it or its user if another installation needs
them. The uninstaller above does not perform these steps.

1. Stop all Raisepon polling, provisioning and backup jobs, including jobs from
   other installations, and prevent application writes. Ensure MariaDB is
   running and confirm that `raisepon` on the local server is the intended
   database. Adjust the commands below if your deployment uses different names
   or a different server.
2. Make a backup and verify that it can be restored before proceeding:

   ```sh
   sudo sh -c 'umask 077; set -C; mariadb-dump --single-transaction --routines --events --triggers --databases raisepon > /root/raisepon-backup.sql'
   ```

   The command refuses to overwrite an existing backup. If it fails, do not
   proceed; inspect the error and use a new backup path. Store the verified
   backup securely outside the server. The dump does not back up database users
   or their grants.
3. Connect to the local MariaDB server:

   ```sh
   sudo mariadb
   ```

   After confirming the database name, delete it:

   ```sql
   DROP DATABASE `raisepon`;
   ```

4. Only if no other application needs the installer-created account, remove it
   separately in the MariaDB prompt:

   ```sql
   DROP USER 'raisepon'@'localhost';
   ```

   This removes only that exact user and host. Exit with `exit;`. Application
   files, RRDs, logs and saved configuration secrets remain on disk.

## First login

For the default deployment, open `http://your-server-ip/raisepon-3.0/`, or use
your configured HTTPS URL.

After running the installer, sign in as `admin` using the password entered during
installation. The installer removes the seeded visitor account.

On a manual fresh import of `raisepon.sql`, sign in with the seeded administrator account:

- Username: `admin`
- Initial password: `admin123`

The application does not force a password change at sign-in. Change the seeded
password before exposing the site beyond a trusted setup network:

1. Sign in as `admin`.
2. Open **Accounts** in the top navigation.
3. Select **Edit** on the `admin` row.
4. Enter a new unique password of at least 8 characters. Do not leave the password
  field blank; blank means keep the existing password.
5. Keep the account type set to **Admin**, then select **Edit** to save.
6. Sign out and sign back in with the new password to verify the change.

The first successful sign-in also upgrades the seeded legacy password hash. Remove
or disable any other seeded or unused accounts before exposing the service.

## Usage

1. Add at least one OLT and one PON port before adding customers.
2. Create matching line and service profiles on the OLTs before provisioning.
3. Use the ONU workbench to view ONU details and device history.
4. AUTO-registered ONUs appear as unassigned until the scheduled registration job processes them.
5. Configure xPON backups and email recipients to back up OLT startup configurations and the database.

Changing an assigned ONU's service deletes and recreates it on the OLT for
EPON, GPON and XGSPON, interrupting service. The edit form can also reapply the
selected service if the database and OLT are already out of sync. If no service
is selected, the ONU is recreated without supplying profile IDs. A failure
after removal can leave it absent or partially configured; check the OLT before
retrying.
Reapplying a service to a disabled XGSPON ONU is blocked because the configured
XGSPON state OID cannot safely restore its disabled state.

On an ONU details page, **Check live status** queries the OLT immediately and
displays the result and check time separately from the cached status and last
poll. An unreachable OLT or an invalid SNMP response shows Unknown. The live
check does not update the polling cache.

The workbench translates known cached offline-reason codes according to the
ONU's PON type. Unrecognized codes or text remain visible as received.

The workbench's SYNC column compares the database serial/MAC with the OLT's
value at the configured location. Open **OLT ONU inventory** from the workbench,
select an OLT and use **Scan OLT** to refresh the shared inventory. The report
lists OLT entries missing from the database, location conflicts, serial
mismatches and duplicates. It compares the saved scan with current customer
records, including unassigned customers. Scans are read-only and cover the PON
types configured on the selected OLT, not unconfigured PON types. SYNC is
Unknown until a relevant successful scan. A failed scan retains the previous
snapshot and marks it stale; scans older than 24 hours are also marked stale.
An empty SNMP walk is treated as inconclusive rather than proof of an empty OLT.
The existing scheduled `update_data.php` job can still import or change
customers independently and may do so before a discrepancy is reviewed.

## License

The software is provided under the MIT License.

The MIT License (MIT)

Copyright (c) 2017 Ventsislav Velkov a.k.a. Veno

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.