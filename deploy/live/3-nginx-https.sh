#!/usr/bin/env bash
# Step 3 (sudo): the nginx site for new.thefirstage.org and its HTTPS
# certificate. DNS must already point new.thefirstage.org at this server.
# Safe to run again.
#
#   ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/3-nginx-https.sh

source "$(dirname "$0")/common.sh"

say "DNS"
seen="$(getent ahostsv4 "$DOMAIN" | awk 'NR==1 {print $1}')"
[ -n "$seen" ] || fail "$DOMAIN doesn't resolve yet. Add an A record pointing it at this server, wait a few minutes, then run this again."
if ! hostname -I | tr ' ' '\n' | grep -qx "$seen"; then
    fail "$DOMAIN points at $seen, which isn't one of this server's addresses ($(hostname -I)). Fix the A record, then run this again."
fi
echo "$DOMAIN → $seen"

say "Web root link"
ln -sfn "$APP_DIR" "$WEB_LINK"
[ -d "$WEB_LINK/public" ] || fail "$WEB_LINK/public is missing."

site=/etc/nginx/sites-available/$DOMAIN
cert=/etc/letsencrypt/live/$DOMAIN/fullchain.pem

install -m 644 "$REPO_DEPLOY/nginx/reverb.conf" /etc/nginx/snippets/fa-platform-reverb.conf

if [ ! -f "$cert" ]; then
    say "Certificate (first time): a plain HTTP site for the check"
    cat > "$site" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    location ^~ /.well-known/acme-challenge/ { root /var/www/html; default_type text/plain; }
    location / { return 503; }
}
EOF
    ln -sfn "$site" "/etc/nginx/sites-enabled/$DOMAIN"
    nginx -t
    systemctl reload nginx
    certbot certonly --webroot -w /var/www/html -d "$DOMAIN" --non-interactive --keep-until-expiring
fi

say "nginx site"
sed -e "s#__DOMAIN__#$DOMAIN#g" -e "s#__ROOT__#$WEB_LINK/public#g" \
    "$REPO_DEPLOY/nginx/new.thefirstage.org.conf" > "$site"
ln -sfn "$site" "/etc/nginx/sites-enabled/$DOMAIN"

if ! nginx -t; then
    rm -f "/etc/nginx/sites-enabled/$DOMAIN"
    fail "nginx didn't accept the new site; it is switched off again and nothing else changed."
fi
systemctl reload nginx

say "Done"
echo "https://$DOMAIN is served by $APP_DIR (in maintenance mode until the site opens)."
