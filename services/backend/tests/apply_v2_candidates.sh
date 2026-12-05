#!/usr/bin/env bash
set -euo pipefail
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
: "${DB_CONTAINER:?}"
test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 value_ecommerce_ci "$@"; }
test "$(db -e 'SELECT VERSION()' | cut -d. -f1-2)" = 5.7
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 48
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 301
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 89
for file in services/backend/database/upgrade-candidates/{016_commerce_master_data,017_commerce_operations,018_core_business_drafts,019_platform_operations_drafts}.sql; do db < "$file"; done
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 143
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 1407
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 279
echo 'Full V2 candidate chain applied: 143 tables, 1407 columns, 279 foreign keys'
