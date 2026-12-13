#!/usr/bin/env bash
# Export the images from the manifest Dependabot edits for the rest of the job.
set -euo pipefail

images=$(docker compose -f .github/ci/docker-compose.yml config --format json)
php=$(jq -er '.services.php.image' <<< "$images")
composer=$(jq -er '.services.composer.image' <<< "$images")
platform=$(jq -er '.config.platform.php' composer.json)
if [[ $php != "php:$platform."*-cli ]]; then
    echo "::error::The PHP image ($php) must match config.platform.php ($platform) and OVH"
    exit 1
fi
printf 'PHP_IMAGE=%s\nCOMPOSER_IMAGE=%s\n' "$php" "$composer" >> "$GITHUB_ENV"
