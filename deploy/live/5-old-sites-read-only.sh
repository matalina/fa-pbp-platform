#!/usr/bin/env bash
# Step 5 (sudo, switch day): makes the old forum and the WordPress site
# and wiki read-only. Everyone can still read them; nothing can be
# posted, edited, sent or registered, and WordPress can't be signed in
# to. Undo it with 5-old-sites-writable.sh. Safe to run again.
#
#   ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/5-old-sites-read-only.sh

source "$(dirname "$0")/common.sh"

snippets=/etc/nginx/snippets
stamp="$(date +%Y%m%d-%H%M%S)"

cat > "$snippets/fa-readonly-mybb.conf" <<'EOF'
# The old forum is read-only (The First Age moved to its new site).
# Reading works; posting, editing, messages and sign-ups don't.
set $fa_readonly "";
if ($request_method = POST) { set $fa_readonly "post"; }
if ($uri ~* "^/(newthread|newreply|editpost|private|xmlhttp|usercp2?|moderation|polls|reputation|report|sendthread|warnings|managegroup|calendar|attachment)\.php$") { set $fa_readonly "${fa_readonly}+write"; }
if ($fa_readonly = "post+write") { return 403; }
if ($args ~* "(^|&)action=(do_)?register") { return 403; }
EOF

cat > "$snippets/fa-readonly-wordpress.conf" <<'EOF'
# The old WordPress site and wiki are read-only (The First Age moved to
# its new site). Reading works; signing in, editing and comments don't.
set $fa_readonly "";
if ($request_method = POST) { set $fa_readonly "post"; }
if ($uri ~* "^/(wp-admin/|wp-login\.php|wp-comments-post\.php|xmlrpc\.php|wp-json/)") { set $fa_readonly "${fa_readonly}+write"; }
if ($fa_readonly = "post+write") { return 403; }
EOF

add_include() {
    local file="$1" snippet="$2"
    if grep -q "include snippets/$snippet;" "$file"; then
        echo "  already read-only: $file"
        return
    fi
    cp "$file" "$file.before-readonly-$stamp"
    # Right after each server_name line of the site.
    sed -i "s#^\(\s*server_name [^;]*;\)#\1\n    include snippets/$snippet;#" "$file"
    echo "  read-only: $file (copy saved as $file.before-readonly-$stamp)"
}

say "Old sites"
add_include /etc/nginx/sites-available/forums.thefirstage.org fa-readonly-mybb.conf
add_include /etc/nginx/sites-available/thefirstage.org fa-readonly-wordpress.conf

if ! nginx -t; then
    for f in forums.thefirstage.org thefirstage.org; do
        [ -f "/etc/nginx/sites-available/$f.before-readonly-$stamp" ] && cp "/etc/nginx/sites-available/$f.before-readonly-$stamp" "/etc/nginx/sites-available/$f"
    done
    fail "nginx didn't accept the change; both sites are back as they were."
fi
systemctl reload nginx

say "Check"
code="$(curl -s -o /dev/null -w '%{http_code}' -X POST https://forums.thefirstage.org/newreply.php)"
echo "Posting a reply on the old forum now answers $code (403 means read-only)."
code="$(curl -s -o /dev/null -w '%{http_code}' https://forums.thefirstage.org/)"
echo "Reading the old forum answers $code."

say "Done"
