#!/usr/bin/env bash
# Step 1 (sudo): PHP extensions, a PHP-FPM pool for the new site, and
# automatic security updates. Safe to run again.
#
#   ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/1-php-and-updates.sh

source "$(dirname "$0")/common.sh"

say "PHP extensions"
need=()
for ext in bcmath ctype curl dom fileinfo intl mbstring openssl pcntl pdo_mysql sockets tokenizer xml zip gd; do
    php -m | grep -qix "$ext" || need+=("php$PHP_VERSION-$ext")
done
if [ ${#need[@]} -gt 0 ]; then
    apt-get update -q
    apt-get install -y -q "${need[@]}"
else
    echo "All the extensions the site needs are installed."
fi

say "PHP-FPM pool fa-platform (runs as $APP_USER)"
cat > "/etc/php/$PHP_VERSION/fpm/pool.d/fa-platform.conf" <<EOF
; The First Age platform ($DOMAIN). Written by deploy/live/1-php-and-updates.sh.
[fa-platform]
user = $APP_USER
group = $APP_USER
listen = /run/php/fa-platform.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
php_admin_value[upload_max_filesize] = 16M
php_admin_value[post_max_size] = 20M
php_admin_value[memory_limit] = 256M
EOF
"php-fpm$PHP_VERSION" -t
systemctl reload "php$PHP_VERSION-fpm"

say "Automatic security updates"
apt-get install -y -q unattended-upgrades
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF
systemctl enable --now unattended-upgrades
unattended-upgrade --dry-run >/dev/null && echo "Security updates install themselves every day."

say "Disk space"
df -h / | tail -1
echo "The import downloads about 2 GB of images into $APP_DIR/storage."

say "Done"
