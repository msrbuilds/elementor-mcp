#!/usr/bin/env bash
# Only for the fresh CI installation owned by this job.
set -euo pipefail
: "${EMCP_WP_ROOT:?Missing WordPress root}" "${EDITION:?Missing edition}" "${WP_VERSION:?Missing version}"
wp_site() { wp --path="$EMCP_WP_ROOT" "$@"; }
test ! -e "$EMCP_WP_ROOT/wp-config.php"
test "$(wp_site core version)" = "$WP_VERSION"
case "$EDITION" in
  free) slug=emcp-tools ;;
  pro) slug=emcp-pro ;;
  lite) slug=emcp-lite ;;
  *) exit 2 ;;
esac
db="emcp_ci_${EDITION}_${RANDOM}_${RANDOM}"
wp_site config create --dbname="$db" --dbhost=127.0.0.1 --dbuser=root --dbpass=disposable --skip-check
php -r '(new mysqli("127.0.0.1","root","disposable"))->query("CREATE DATABASE " . $argv[1]);' "$db"
wp_site core install --url=http://localhost --title=EMCP --admin_user=ciadmin \
  --admin_email=ci@example.test --admin_password="$(openssl rand -hex 24)" --skip-email
wp_site plugin install mcp-adapter --version=0.7.4 --activate
wp_site config set WP_HTTP_BLOCK_EXTERNAL true --raw
dest="$EMCP_WP_ROOT/wp-content/plugins/$slug"
mkdir "$dest"
cp -R emcp-tools.php assets includes vendor "$dest/"
for folder in languages prompts bin; do
  if [[ -d "$folder" ]]; then cp -R "$folder" "$dest/"; fi
done
if [[ "$EDITION" == pro ]]; then
  test -f pro/includes/class-map-pro.php
  touch "$dest/.emcp-pro"
  php tests/support/set-autoloader-edition.php "$dest/vendor" pro
  cp -R pro/includes/. "$dest/includes/"
  cp -R pro/assets/. "$dest/assets/"
  cp -R pro/skills pro/connector "$dest/"
fi
wp_site plugin activate "$slug"
wp_site plugin is-active "$slug"
wp_site eval-file "$PWD/tests/ci/wordpress.php" --user=ciadmin
wp_site plugin deactivate "$slug"
