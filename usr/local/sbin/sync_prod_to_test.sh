#!/usr/bin/env bash
set -euo pipefail

# --- Safety Guard: Never run on production ---
CURRENT_HOST=$(hostname -s)
if [[ "$CURRENT_HOST" == "pvl-mysql-1" || "$CURRENT_HOST" == pvl-* ]]; then
  echo "ERROR: Refusing to run on production host '${CURRENT_HOST}'!" >&2
  exit 1
fi

# --- Configuration ---
PROD_HOST="pvl-mysql-1.freelibrary.org"
PROD_SSH_USER="db_reader"
SSH_KEY="/etc/db-sync/id_rsa_backup_pvl_mysql"
KNOWN_HOSTS="/etc/db-sync/known_hosts"
MYSQL_CNF="/etc/db-sync/my.cnf"
DB_NAME="vufind"
LOCAL_BACKUP_DIR="/var/backups/mysql"
TIMESTAMP=$(date +%F_%H%M%S)
PRE_REFRESH_BACKUP="${LOCAL_BACKUP_DIR}/${DB_NAME}_test_pre_refresh_${TIMESTAMP}.sql.gz"
PROD_DUMP="/tmp/${DB_NAME}_prod_${TIMESTAMP}.sql.gz"
START_SECONDS=$SECONDS

log() {
  echo "[$(date '+%F %T')] $*"
}

# Cleanup temp dump file automatically on exit or error
trap 'rm -f "$PROD_DUMP"' EXIT

mkdir -p "$LOCAL_BACKUP_DIR"

log "=== Starting refresh of '${DB_NAME}' from ${PROD_HOST} ==="

log "[1/5] Backing up current test database to ${PRE_REFRESH_BACKUP}..."
mysqldump --defaults-extra-file="$MYSQL_CNF" --single-transaction --routines --triggers --no-tablespaces "$DB_NAME" | gzip > "$PRE_REFRESH_BACKUP"

log "[2/5] Dumping '${DB_NAME}' from ${PROD_HOST}..."
ssh -T -i "$SSH_KEY" -o UserKnownHostsFile="$KNOWN_HOSTS" "${PROD_SSH_USER}@${PROD_HOST}" > "$PROD_DUMP"

log "[3/5] Restoring production dump into test database '${DB_NAME}'..."
gunzip < "$PROD_DUMP" | mysql --defaults-extra-file="$MYSQL_CNF" "$DB_NAME"

log "[4/5] Sanitizing sensitive tables on test..."
mysql --defaults-extra-file="$MYSQL_CNF" "$DB_NAME" <<'SQL'
TRUNCATE TABLE session;
SQL

log "[5/5] Cleaning up old pre-refresh backups (keeping last 10)..."
ls -1t "${LOCAL_BACKUP_DIR}/${DB_NAME}_test_pre_refresh_"*.sql.gz 2>/dev/null | tail -n +11 | xargs -r rm -f

ELAPSED=$((SECONDS - START_SECONDS))
log "=== Done! '${DB_NAME}' refreshed and sanitized on ${CURRENT_HOST} in ${ELAPSED}s ==="
