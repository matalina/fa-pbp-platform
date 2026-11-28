#!/usr/bin/env bash
# Step 4 (sudo): the background services: Reverb (chat and live
# notifications), the SSR renderer, the queue worker and the scheduler.
# Run it after the site is built (composer install, npm run build:ssr)
# and .env is filled in. Safe to run again: it restarts them.
#
#   ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/4-services.sh

source "$(dirname "$0")/common.sh"

[ -f "$APP_DIR/.env" ] || fail "$APP_DIR/.env is missing: fill it in first (docs/go-live.md)."
[ -f "$APP_DIR/bootstrap/ssr/ssr.js" ] || [ -f "$APP_DIR/bootstrap/ssr/ssr.mjs" ] || fail "The SSR build is missing: run npm run build:ssr as $APP_USER first."

say "systemd units"
for unit in fa-reverb.service fa-queue.service fa-ssr.service fa-scheduler.service fa-scheduler.timer; do
    sed -e "s#^User=.*#User=$APP_USER#" -e "s#^Group=.*#Group=$APP_USER#" \
        -e "s#^WorkingDirectory=.*#WorkingDirectory=$APP_DIR#" \
        "$REPO_DEPLOY/systemd/$unit" > "/etc/systemd/system/$unit"
    echo "  $unit"
done
systemctl daemon-reload

say "Starting them"
systemctl enable --now fa-reverb.service fa-queue.service fa-ssr.service fa-scheduler.timer
systemctl restart fa-reverb.service fa-queue.service fa-ssr.service

sleep 3
systemctl --no-pager --lines=0 status fa-reverb.service fa-queue.service fa-ssr.service fa-scheduler.timer | grep -E '●|Active:'

say "Done"
