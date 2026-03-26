#!/bin/sh
set -eu

mc alias set local http://minio:9000 "$MINIO_ROOT_USER" "$MINIO_ROOT_PASSWORD"
mc mb --ignore-existing "local/$MINIO_BUCKET_BACKUPS"
mc anonymous set private "local/$MINIO_BUCKET_BACKUPS"

if [ -n "${MINIO_BUCKET_MANAGED_BACKUPS:-}" ]; then
  mc mb --ignore-existing "local/$MINIO_BUCKET_MANAGED_BACKUPS"
  mc anonymous set private "local/$MINIO_BUCKET_MANAGED_BACKUPS"
fi
