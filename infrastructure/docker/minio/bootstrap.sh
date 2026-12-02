#!/usr/bin/env bash
# One-shot MinIO bootstrap (idempotent; safe to run on every `docker compose up`).
#  - private bucket: no anonymous access (documents; signed URLs only)
#  - public bucket:  anonymous read-only download (public assets)
#  - app user:       least-privilege credentials used by Laravel (not root)
set -euo pipefail

export MC_CONFIG_DIR=/tmp/mc
export MC_HOST_ytp="http://${MINIO_ROOT_USER}:${MINIO_ROOT_PASSWORD}@minio:9000"

mc mb --ignore-existing "ytp/${MINIO_BUCKET_PRIVATE}"
mc mb --ignore-existing "ytp/${MINIO_BUCKET_PUBLIC}"
# Separate private bucket for the isolated end-to-end runs (D-088): their sweeps never see real files.
mc mb --ignore-existing "ytp/${MINIO_BUCKET_PRIVATE_E2E}"
mc anonymous set none     "ytp/${MINIO_BUCKET_PRIVATE}"
mc anonymous set none     "ytp/${MINIO_BUCKET_PRIVATE_E2E}"
mc anonymous set download "ytp/${MINIO_BUCKET_PUBLIC}"

cat > /tmp/ytp-app-policy.json <<JSON
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": ["s3:GetBucketLocation", "s3:ListBucket"],
      "Resource": ["arn:aws:s3:::${MINIO_BUCKET_PRIVATE}", "arn:aws:s3:::${MINIO_BUCKET_PRIVATE_E2E}", "arn:aws:s3:::${MINIO_BUCKET_PUBLIC}"]
    },
    {
      "Effect": "Allow",
      "Action": ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"],
      "Resource": ["arn:aws:s3:::${MINIO_BUCKET_PRIVATE}/*", "arn:aws:s3:::${MINIO_BUCKET_PRIVATE_E2E}/*", "arn:aws:s3:::${MINIO_BUCKET_PUBLIC}/*"]
    }
  ]
}
JSON

mc admin policy create ytp ytp-app /tmp/ytp-app-policy.json 2>/dev/null \
  || echo "policy ytp-app already exists (kept)"
mc admin user add ytp "${MINIO_APP_USER}" "${MINIO_APP_PASSWORD}"
mc admin policy attach ytp ytp-app --user "${MINIO_APP_USER}" 2>/dev/null \
  || echo "policy already attached"

echo "MinIO bootstrap complete."
