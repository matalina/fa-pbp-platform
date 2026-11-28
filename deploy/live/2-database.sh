#!/usr/bin/env bash
# Step 2 (sudo): the new site's MySQL database and user, read access to
# the old forum and WordPress tables, and the database added to the
# nightly dumps. The password is made here and saved for the site's
# owner only; it is never printed. Safe to run again (it keeps the
# password it made the first time).
#
#   ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/2-database.sh

source "$(dirname "$0")/common.sh"

conf="$APP_HOME/.config/fa-platform"
pass_file="$conf/db.pass"
backup_cnf="$APP_HOME/.config/fa-backup/$DB_NAME.cnf"

install -d -m 700 -o "$APP_USER" -g "$APP_USER" "$conf" "$APP_HOME/.config/fa-backup"

if [ ! -s "$pass_file" ]; then
    say "Making a password for the $DB_USER database user"
    umask 077
    openssl rand -base64 33 | tr -d '/+=\n' | cut -c1-40 > "$pass_file"
    chown "$APP_USER:$APP_USER" "$pass_file"
    chmod 600 "$pass_file"
fi
pass="$(cat "$pass_file")"

say "Database $DB_NAME and user $DB_USER"
mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$pass';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$pass';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
-- The import only reads the old forum (mybb_) and WordPress (wp_) tables.
GRANT SELECT ON \`$OLD_DB\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
echo "Created (or kept) $DB_NAME, with SELECT on $OLD_DB."

say "Nightly dumps"
umask 077
printf '[client]\nuser=%s\npassword=%s\n' "$DB_USER" "$pass" > "$backup_cnf"
chown "$APP_USER:$APP_USER" "$backup_cnf"
chmod 600 "$backup_cnf"

dump="$APP_HOME/bin/fa-db-dump.sh"
if [ -f "$dump" ] && grep -q '^DBS=(fa_home)' "$dump"; then
    runuser -u "$APP_USER" -- sed -i 's/^DBS=(fa_home)/DBS=(fa_home fa_platform)/' "$dump"
    echo "Added $DB_NAME to $dump."
elif [ -f "$dump" ] && grep -q "^DBS=(.*$DB_NAME" "$dump"; then
    echo "$DB_NAME is already in the nightly dumps."
else
    echo "Couldn't find DBS=(fa_home) in $dump: add $DB_NAME to its DBS list by hand."
fi

say "Done"
echo "The password is in $pass_file (only $APP_USER can read it). Put it in .env as DB_PASSWORD."
