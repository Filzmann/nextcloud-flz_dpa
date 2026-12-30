#!/usr/bin/env bash
set -euo pipefail

ddev_project="${DPA_DDEV_PROJECT:-$(cd "$(dirname "$0")/../../nextcloud-dev" && pwd)}"

run_smoke() {
    local file="$1"
    (cd "$ddev_project" && ddev exec -d /var/www/html/html php -r \
        "define('OC_CONSOLE', true); require '/var/www/html/html/custom_apps/flz_dpa/tests/Integration/${file}';")
}

run_smoke CaseRepositoryDdevSmoke.php
run_smoke CaseStoreServiceWiringDdevSmoke.php
