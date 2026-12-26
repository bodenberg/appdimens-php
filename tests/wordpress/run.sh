#!/usr/bin/env bash
# Installs a real WordPress, activates the zip of the plugin and reads the pages like a visitor and like an editor.
# Needs WP-CLI, a MySQL or MariaDB server and dist/appdimens-wordpress.zip (php tools/build-wordpress.php).
#   WP_VERSION=latest DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD=root tests/wordpress/run.sh
set -euo pipefail

root=$(cd "$(dirname "$0")/../.." && pwd)
site=$(mktemp -d)
url=http://127.0.0.1:8181
wp() { command wp --allow-root --path="$site" "$@"; }

fail() {
  echo "FAILED: $1"
  [ -f "$site/wp-content/debug.log" ] && cat "$site/wp-content/debug.log"
  exit 1
}
has() { grep -qF -- "$2" "$1" || { head -c 3000 "$1"; fail "$3 (missing: $2)"; }; echo "ok: $3"; }
hasnt() { ! grep -qF -- "$2" "$1" || fail "$3 (found: $2)"; echo "ok: $3"; }

wp core download --version="${WP_VERSION:-latest}" --quiet
wp config create --dbname=appdimens_test --dbuser="${DB_USER:-root}" --dbpass="${DB_PASSWORD-root}" --dbhost="${DB_HOST:-127.0.0.1}" --quiet
wp config set WP_DEBUG true --raw --quiet
wp config set WP_DEBUG_LOG true --raw --quiet
wp config set WP_DEBUG_DISPLAY false --raw --quiet
wp db reset --yes --quiet 2>/dev/null || wp db create --quiet
wp core install --url="$url" --title=Test --admin_user=admin --admin_password=secret --admin_email=admin@example.com --skip-email --quiet
echo "WordPress $(wp core version), PHP $(php -r 'echo PHP_VERSION;')"
wp plugin install "$root/dist/appdimens-wordpress.zip" --activate

post=$(wp post create --post_status=publish --post_title=Sizes --porcelain --post_content='<!-- wp:group {"className":"p:16sdp fs@sw600:18pwssp"} --><div class="wp-block-group p:16sdp fs@sw600:18pwssp"><!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph --></div><!-- /wp:group -->')
php -S 127.0.0.1:8181 -t "$site" >"$site/server.log" 2>&1 &
trap 'kill %1' EXIT
curl -s -o /dev/null --retry 20 --retry-connrefused --retry-delay 1 "$url/"

page=$site/page.html
curl -sS "$url/?p=$post" -L >"$page"
has "$page" '<style id="appdimens">' 'the variables are in the page'
has "$page" '--sdp:calc(min(100vw, 100vh) / 300)' 'with their values'
has "$page" '.p\:16sdp{padding:calc(16 * var(--sdp))}' 'the class of the block has its rule'
has "$page" '--pwssp:' 'a class brings a strategy that is not in the settings'
sed '/<\/head>/q' "$page" >"$site/head.html"
has "$site/head.html" '<style id="appdimens-rules">' 'the rules are in the head'

# Settings: a good document is saved, a bad one is refused and the good one stays.
jar=$site/cookies
curl -sS -o /dev/null -c "$jar" -b "$jar" "$url/wp-login.php"
curl -sS -o /dev/null -c "$jar" -b "$jar" -d 'log=admin&pwd=secret&testcookie=1' "$url/wp-login.php"
settings=$site/settings.html
save() {
  curl -sS -b "$jar" "$url/wp-admin/options-general.php?page=appdimens" >"$settings"
  nonce=$(sed -n 's/.*name="_wpnonce" value="\([^"]*\)".*/\1/p' "$settings" | head -1)
  curl -sS -L -b "$jar" --data-urlencode "option_page=appdimens" --data-urlencode "action=update" --data-urlencode "_wpnonce=$nonce" \
    --data-urlencode "_wp_http_referer=/wp-admin/options-general.php?page=appdimens" \
    --data-urlencode 'appdimens[strategies][]=scaled' --data-urlencode 'appdimens[strategies][]=auto' --data-urlencode 'appdimens[strategies][]=<script>' \
    --data-urlencode "appdimens[custom]=$1" "$url/wp-admin/options.php" >"$settings"
}
save '{"id":"brand","curve":{"type":"constant","factor":1.25}}'
has "$settings" 'class="form-table"' 'the settings page opens'
save '{"id":"brand","curve":"</textarea><script>alert(1)</script>"}'
has "$settings" 'The custom strategies were not saved' 'a bad document is refused'
hasnt "$settings" '<script>alert(1)' 'and shown as text only'
curl -sS -L "$url/?p=$post" >"$page"
has "$page" '--cdp-brand:1.25px' 'the good document stays'
has "$page" '--asdp:' 'a strategy chosen in the settings is in the page'

editor=$site/editor.html
curl -sS -b "$jar" "$url/wp-admin/post.php?post=$post&action=edit" >"$editor"
has "$editor" 'wp-block-group' 'the editor opens'
has "$editor" '--sdp:' 'the editor has the variables'
has "$editor" '18 * var(--pwssp)' 'the editor has the rules of the post'

wp plugin deactivate appdimens --quiet
wp plugin uninstall appdimens --quiet
[ "$(wp option list --search=appdimens --format=count)" = 0 ] || fail 'the option stays after the plugin is removed'
echo 'ok: nothing stays after the plugin is removed'
if [ -f "$site/wp-content/debug.log" ] && grep -i appdimens "$site/wp-content/debug.log"; then fail 'PHP notices from the plugin'; fi
echo 'ok: no PHP notices'
