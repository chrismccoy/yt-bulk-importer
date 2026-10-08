#!/usr/bin/env bash
# Throwaway WordPress on SQLite for development and tests.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_DIR="${YTBI_WP_DIR:-$(dirname "$PLUGIN_DIR")/ytbi-sandbox}"
mkdir -p "$WP_DIR"
WP_DIR="$(cd "$WP_DIR" && pwd)"

wp() { php -d error_reporting=8191 "$WP_DIR/wp-cli.phar" --path="$WP_DIR" "$@"; }

if [ ! -f "$WP_DIR/wp-cli.phar" ]; then
	curl -fsSL -o "$WP_DIR/wp-cli.phar" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
fi

if [ ! -f "$WP_DIR/wp-load.php" ]; then
	wp core download
fi

SQLITE_DIR="$WP_DIR/wp-content/plugins/sqlite-database-integration"
if [ ! -d "$SQLITE_DIR" ]; then
	curl -fsSL -o "$WP_DIR/sqlite.zip" https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip
	unzip -q "$WP_DIR/sqlite.zip" -d "$WP_DIR/wp-content/plugins"
	rm "$WP_DIR/sqlite.zip"
fi
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE_DIR#" \
	-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$SQLITE_DIR/db.copy" > "$WP_DIR/wp-content/db.php"

if [ ! -f "$WP_DIR/wp-config.php" ]; then
	wp config create --dbname=wordpress --dbuser=unused --dbpass=unused --skip-check
	wp config set WP_DEBUG true --raw
	wp config set WP_DEBUG_LOG true --raw
	wp config set WP_DEBUG_DISPLAY false --raw
fi

if ! wp core is-installed 2>/dev/null; then
	wp core install --url=http://localhost:8888 --title="YTBI Sandbox" \
		--admin_user=admin --admin_password=password --admin_email=admin@example.org --skip-email
	wp rewrite structure '/%postname%/'
fi
wp option update home http://localhost:8888 >/dev/null
wp option update siteurl http://localhost:8888 >/dev/null

ln -sfn "$PLUGIN_DIR" "$WP_DIR/wp-content/plugins/yt-bulk-importer"
if [ -f "$PLUGIN_DIR/yt-bulk-importer.php" ]; then
	wp plugin activate yt-bulk-importer
fi

echo "Sandbox ready: $WP_DIR (WordPress $(wp core version))"
echo "Browse: composer serve, then http://localhost:8888/wp-admin (admin / password)"
