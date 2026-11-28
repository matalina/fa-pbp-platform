# Shared settings for the live-server scripts in this folder. Each script
# is run with sudo by the site's owner, one step at a time (see
# docs/go-live.md). Nothing here holds a password or key.

set -euo pipefail

APP_USER=alicia
APP_HOME=/home/alicia
APP_DIR=/home/alicia/projects/fa-pbp-platform
WEB_LINK=/var/www/fa-platform
DOMAIN=new.thefirstage.org
PHP_VERSION=8.5
DB_NAME=fa_platform
DB_USER=fa_platform
OLD_DB=fa_home

say() { printf '\n== %s\n' "$*"; }
fail() { printf '\n!! %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" = 0 ] || fail "Run this with sudo."
[ -d "$APP_DIR" ] || fail "$APP_DIR doesn't exist yet: clone the repository there first (docs/go-live.md, step 1)."

REPO_DEPLOY="$APP_DIR/deploy"
