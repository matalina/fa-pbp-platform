#!/usr/bin/env bash
# Rollback for step 5 (sudo): the old forum and WordPress site work
# normally again.
#
#   ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/5-old-sites-writable.sh

source "$(dirname "$0")/common.sh"

for f in forums.thefirstage.org thefirstage.org; do
    file="/etc/nginx/sites-available/$f"
    sed -i '/include snippets\/fa-readonly-\(mybb\|wordpress\)\.conf;/d' "$file"
    echo "  writable again: $file"
done

nginx -t
systemctl reload nginx
echo "Done. The old forum and WordPress accept posts and sign-ins again."
