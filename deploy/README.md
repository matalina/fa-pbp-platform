# Server setup files

Copies of what runs on the server, kept here so the live server can be set
up the same way. Paths assume the app lives in
`/home/matalina/projects/fa-pbp-platform` and runs as `matalina`; adjust
`User`, `Group` and `WorkingDirectory` for another server.

| File                                      | Install to                                    | What it does                                        |
| ----------------------------------------- | --------------------------------------------- | --------------------------------------------------- |
| `systemd/fa-reverb.service`               | `/etc/systemd/system/`                        | Laravel Reverb websockets on 127.0.0.1:8080         |
| `systemd/fa-queue.service`                | `/etc/systemd/system/`                        | Queue worker: notifications and Discord posts       |
| `systemd/fa-scheduler.service` + `.timer` | `/etc/systemd/system/`                        | `schedule:run` every minute (pruning, Who's online) |
| `nginx/reverb.conf`                       | `include` it in the site's `server { }` block | Passes `/app` (websockets) to Reverb                |

The SSR service (`fa-ssr`) is set up the same way.

```sh
sudo cp deploy/systemd/fa-* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now fa-reverb fa-queue fa-scheduler.timer
```

`.env` needs `BROADCAST_CONNECTION=reverb`, `QUEUE_CONNECTION=database` and the
`REVERB_*` values (see `.env.example`; generate a new id, key and secret for
each server). After each deploy:

```sh
php artisan queue:restart
php artisan reverb:restart
composer build:ssr
```
