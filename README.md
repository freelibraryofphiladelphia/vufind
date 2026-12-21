# VuFind MySQL Production-to-Test Sync

This is a **standalone orphan branch** (`vufind-db-sync`) dedicated strictly to automated production-to-test database refresh scripts, cron schedules, and log rotation configurations for the test MySQL server (`tvl-mysql-1`).

> **IMPORTANT:** Do **not** merge this branch with `master` or `develop` (which hold the VuFind 11 web frontend), nor deploy these files to production (`pvl-mysql-1`). Target all Pull Requests for database sync changes directly to `vufind-db-sync`. Both `deploy.sh` and `sync_prod_to_test.sh` enforce hostname safety checks that refuse to run on `pvl-mysql-1`.

## Overview
This setup automatically refreshes the `vufind` MySQL database on the test server (`tvl-mysql-1`) from the production server (`pvl-mysql-1`). It uses a **pull architecture**: `tvl-mysql-1` connects over SSH as a restricted, read-only user (`db_reader`) on production, streams a compressed `mysqldump` snapshot, backs up the existing test database beforehand, restores the production data, and truncates active session tokens.

---

## Standard Workflow

### 1. Deploy Updates to `tvl-mysql-1`
1. Pull the latest changes into `/opt/vufind-db-sync`:
   ```bash
   cd /opt/vufind-db-sync && sudo git pull origin vufind-db-sync
   ```
2. Run the deployment script to install updated files into `/usr/local/sbin/` and `/etc/`:
   ```bash
   sudo /opt/vufind-db-sync/deploy.sh
   ```

### 2. Roll Back Test Database to a Pre-Refresh Backup
Restore from one of the 10 retained backups in `/var/backups/mysql/`:
```bash
gunzip < /var/backups/mysql/vufind_test_pre_refresh_YYYY-MM-DD_HHMMSS.sql.gz | sudo mysql vufind
```

### 3. Run a Manual Sync On-Demand
```bash
sudo /usr/local/sbin/sync_prod_to_test.sh | sudo tee -a /var/log/vufind-db-sync.log
```

### 4. Editing via Pull Request (Recommended)
1. Check out `vufind-db-sync` locally (or via `git worktree add ../vufind-db-sync vufind-db-sync`).
2. Create a feature branch off `vufind-db-sync` (e.g., `git checkout -b feature/update-sync-sanitization`).
3. Edit the target file(s), push your feature branch, and open a Pull Request with **`vufind-db-sync`** as the base branch.

### 5. Check Logs & Backup Retention
```bash
tail -n 30 /var/log/vufind-db-sync.log
ls -lh /var/backups/mysql/
```

### 6. Initial Clone on a Fresh Server Setup
```bash
sudo git clone --branch vufind-db-sync --single-branch https://github.com /opt/vufind-db-sync
sudo /opt/vufind-db-sync/deploy.sh
ssh-keyscan -H pvl-mysql-1 | grep -v '^#' | sudo tee /etc/db-sync/known_hosts > /dev/null
sudo chmod 644 /etc/db-sync/known_hosts
```

### 7. Grant `db_reader` Access to an Additional Database
On `pvl-mysql-1`, run:
```sql
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON <new_database>.* TO 'db_reader'@'localhost';
FLUSH PRIVILEGES;
```
*(If using the forced SSH `command="..."` wrapper in `/home/db_reader/.ssh/authorized_keys`, update the `mysqldump` arguments accordingly.)*

---

## Directory Structure

All tracked files mirror the test server's root filesystem (`/`) 1-to-1, ordered from highest to lowest operational priority:

| Repository Path | Live Server Path (`tvl-mysql-1`) | Purpose |
| :--- | :--- | :--- |
| `usr/local/sbin/sync_prod_to_test.sh` | `/usr/local/sbin/sync_prod_to_test.sh` | Main database backup, sync, and sanitization script (`chmod 700`) |
| `deploy.sh` | `/opt/vufind-db-sync/deploy.sh` | Deploys tracked files to `/` with strict `root` ownership and permissions |
| `etc/db-sync/my.cnf.example` | `/etc/db-sync/my.cnf` | Template for local MySQL `root` client configuration (`chmod 600`) |
| `etc/cron.d/vufind-db-sync` | `/etc/cron.d/vufind-db-sync` | Daily cron schedule (`0 0 * * *` — runs at 12:00 AM EST) |
| `etc/logrotate.d/vufind-db-sync` | `/etc/logrotate.d/vufind-db-sync` | Monthly log rotation config for `/var/log/vufind-db-sync.log` |

> **Note on Host-Specific Files:** `/etc/db-sync/id_rsa_backup_pvl_mysql`, `/etc/db-sync/known_hosts`, and live `/etc/db-sync/my.cnf` are intentionally untracked via `.gitignore` and managed directly on `tvl-mysql-1`.

---

## Architecture & Security Controls

### Production Server (`pvl-mysql-1`)
* **Linux Account:** `db_reader` (no password login, no `sudo` privileges).
* **MySQL Account:** `'db_reader'@'localhost'` scoped strictly to read-only privileges on `vufind.*` (`SELECT`, `SHOW VIEW`, `TRIGGER`, `LOCK TABLES`).
* **MySQL Credentials:** `/home/db_reader/.my.cnf` (`chmod 600`, owned by `db_reader:db_reader`).
* **SSH Key Restriction (`/home/db_reader/.ssh/authorized_keys`):**
  The test server's public key is restricted to the `tvl-mysql-1` source IP, locked down with a forced `command="..."` directive, and has all forwarding/PTY disabled so it can **only** execute `mysqldump` on `vufind`:
  ```text
  from="<TVL_MYSQL_1_IP>",command="mysqldump --single-transaction --routines --triggers --no-tablespaces vufind | gzip",no-port-forwarding,no-X11-forwarding,no-agent-forwarding,no-pty ssh-rsa <PUBLIC_KEY> test-server-db-sync
  ```

### Test Server (`tvl-mysql-1`)
* **Configuration Directory:** `/etc/db-sync/` (`chmod 700`, owned by `root:root`)
  * `/etc/db-sync/id_rsa_backup_pvl_mysql` (`chmod 600`) — SSH private key for `db_reader@pvl-mysql-1`.
  * `/etc/db-sync/known_hosts` (`chmod 644`) — Pinned SSH host fingerprint for `pvl-mysql-1`.
  * `/etc/db-sync/my.cnf` (`chmod 600`) — Local MySQL `root` client config (authenticates via Ubuntu `auth_socket` with no stored password).
* **Local Pre-Refresh Backups:** `/var/backups/mysql/` (retains the **10 most recent** `.sql.gz` backups before each overwrite).
* **Log File:** `/var/log/vufind-db-sync.log` (rotated via `/etc/logrotate.d/vufind-db-sync`).

---

## Firewall (UFW) Controls
Both servers enforce `default deny (incoming)` with no `Anywhere` rules:

### `pvl-mysql-1`
* **MySQL (`3306/tcp`):** Allowed only from the production VuFind frontend (`pvl-catalog-1`).
* **SSH (`22/tcp`):** Allowed only from `tvl-mysql-1` (for nightly `db_reader` sync) and approved admin workstations.

### `tvl-mysql-1`
* **SSH / SFTP (`22/tcp`) & MySQL (`3306/tcp`):** Allowed only from approved admin workstations and test servers (including `tvl-catalog-1`).

