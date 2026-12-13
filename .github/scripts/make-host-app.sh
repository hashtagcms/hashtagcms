#!/usr/bin/env bash
# Make a fresh Laravel app that requires this package from its checkout (a path repository), the way
# the tests and the install check run it. Usage: make-host-app.sh <package dir> <app dir> [extra dev packages...]
set -euo pipefail

PACKAGE="$(cd "$1" && pwd)"
APP="$2"
shift 2

composer create-project --no-interaction --prefer-dist --no-progress laravel/laravel "$APP" "^13.0"
cd "$APP"
composer config repositories.hashtagcms "{\"type\":\"path\",\"url\":\"$PACKAGE\",\"options\":{\"symlink\":true}}"
composer config minimum-stability dev
composer config prefer-stable true
composer require --no-interaction --no-progress "hashtagcms/hashtagcms:@dev"
composer require --dev --no-interaction --no-progress -W "laravel/dusk:^8.0" "$@"

# The package's tests are autoloaded from the app, as in a local packages-testing app.
# shellcheck disable=SC2016 # PHP code: the $ signs are PHP variables.
php -r '$f = "composer.json"; $j = json_decode(file_get_contents($f), true);
  $j["autoload-dev"]["psr-4"]["HashtagCms\\Tests\\"] = "vendor/hashtagcms/hashtagcms/tests/";
  file_put_contents($f, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");'
composer dump-autoload --no-interaction
touch database/dusk.sqlite

# cms:install comments out Laravel's stock welcome route so / reaches HashtagCMS; the tests don't run cms:install,
# so do the same here (otherwise / answers Laravel's welcome page).
printf '<?php\n\n// Laravel welcome route removed so / reaches HashtagCMS.\n' > routes/web.php
