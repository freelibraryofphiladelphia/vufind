#!/usr/bin/env bash
set -euo pipefail

# --- Safety Guard: Never run on production ---
CURRENT_HOST=$(hostname -s)
if [[ "$CURRENT_HOST" == "pvl-mysql-1" || "$CURRENT_HOST" == pvl-* ]]; then
  echo "ERROR: Refusing to deploy on production host '${CURRENT_HOST}'!" >&2
  exit 1
fi

REPO_DIR="/opt/vufind-db-sync"

install -d -m 0700 -o root -g root /etc/db-sync
install -m 0700 -o root -g root "${REPO_DIR}/usr/local/sbin/sync_prod_to_test.sh" /usr/local/sbin/sync_prod_to_test.sh
install -m 0644 -o root -g root "${REPO_DIR}/etc/cron.d/vufind-db-sync" /etc/cron.d/vufind-db-sync
install -m 0644 -o root -g root "${REPO_DIR}/etc/logrotate.d/vufind-db-sync" /etc/logrotate.d/vufind-db-sync

echo "Deployment complete on ${CURRENT_HOST}."
