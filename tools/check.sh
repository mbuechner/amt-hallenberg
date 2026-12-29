#!/usr/bin/env bash
# Lokale Prüfungen ohne Drupal-Bootstrap oder Verbindungsaufbau.
set -euo pipefail
cd "$(dirname "$0")/.."
export COMPOSER_DISABLE_NETWORK=1
composer validate --strict --no-interaction --no-plugins
composer check-platform-reqs --lock --no-plugins >/dev/null
php tools/check-config.php

find web/{modules,themes}/custom -type f \( -name '*.php' -o -name '*.theme' -o -name '*.module' \) -print0 |
  xargs -0 -n1 php -l >/dev/null
for script in web/{modules,themes}/custom/*/js/*.js; do
  node --input-type=module --check < "$script"
done

# Ausschlussregeln auch vor dem ersten Commit prüfen.
for file in .env auth.json config/services.yml config/sync/test.local.yml config/sync/dump.sql vendor/autoload.php \
  web/sites/default/{settings.php,services.yml,files/test.jpg} \
  web/modules/custom/amt_inhalt/data/private.csv backup.sql.gz; do
  if ! git check-ignore --no-index -q -- "$file"; then
    echo "Lokaler Pfad ist nicht ausgeschlossen: $file" >&2
    exit 1
  fi
done
echo 'Composer, PHP, JavaScript und lokale Ausschlüsse geprüft.'
