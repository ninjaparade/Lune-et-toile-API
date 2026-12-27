#!/usr/bin/env bash
set -euo pipefail

#
# Dumps the app's PostgreSQL database (DB_* in .env) to a gzipped plain-SQL file.
# php artisan database:run-backups runs this, then uploads the file to R2 and deletes it.
#
# The R2 upload is done in PHP (the app's r2 disk), so the server only needs pg_dump and gzip.
#
# pg_dump must be the same major version as the database server or newer.
#
# Usage:
#   bash database/backup-postgres.sh --output storage/app/backups/name.sql.gz
#

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
ENV_FILE="$PROJECT_DIR/.env"

if [ ! -f "$ENV_FILE" ]; then
  echo "ERROR: .env file not found at $ENV_FILE" >&2
  exit 1
fi

OUTPUT=""
while [ $# -gt 0 ]; do
  case $1 in
    --output) OUTPUT="$2"; shift ;;
  esac
  shift
done

if [ -z "$OUTPUT" ]; then
  echo "ERROR: --output is required" >&2
  exit 1
fi

load_env() {
  local key="$1" default="${2:-}"
  local val
  val=$(grep -E "^${key}=" "$ENV_FILE" | tail -1 | cut -d'=' -f2- | sed 's/^["'"'"']//;s/["'"'"']$//' | xargs || true)
  echo "${val:-$default}"
}

PG_HOST=$(load_env DB_HOST "127.0.0.1")
PG_PORT=$(load_env DB_PORT "5432")
PG_DATABASE=$(load_env DB_DATABASE "")
PG_USERNAME=$(load_env DB_USERNAME "root")
PG_PASSWORD=$(load_env DB_PASSWORD "")

if [ -z "$PG_DATABASE" ]; then
  echo "ERROR: DB_DATABASE is not set in .env" >&2
  exit 1
fi

for bin in pg_dump gzip; do
  if ! command -v "$bin" >/dev/null 2>&1; then
    echo "ERROR: '${bin}' is not installed on this server." >&2
    exit 1
  fi
done

export PGPASSWORD="$PG_PASSWORD"

mkdir -p "$(dirname "$OUTPUT")"

echo "Dumping ${PG_USERNAME}@${PG_HOST}:${PG_PORT}/${PG_DATABASE} to ${OUTPUT}"

START_TIME=$(date +%s)

pg_dump -h "$PG_HOST" -p "$PG_PORT" -U "$PG_USERNAME" -d "$PG_DATABASE" --no-owner --no-privileges \
  | gzip -c > "$OUTPUT"

if [ ! -s "$OUTPUT" ]; then
  echo "ERROR: Dump is missing or empty." >&2
  rm -f "$OUTPUT"
  exit 1
fi

echo "Dump created: ${OUTPUT} ($(du -h "$OUTPUT" | cut -f1), $(( $(date +%s) - START_TIME ))s)"
