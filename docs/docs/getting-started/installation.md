---
title: Hosting
description: Deploy LaraPaper with Docker Compose or other hosting options.
---

# Hosting

LaraPaper runs anywhere Docker is supported: Raspberry Pi, VPS, NAS, or container platforms (Cloud Run, etc.).

## Supported deployment model

LaraPaper is meant to run as a **single-user** server on a VPS or in a homelab. Multi-user mode (`MULTIUSER_REGISTRATION_ENABLED=1`) is for **trusted environments only**, like family and friends. Full isolation between users is a non-goal: do not run LaraPaper as a public or multi-tenant service, and do not give accounts to people you don't trust.

## Docker Compose (recommended)

Use the production compose file at [docker/prod/docker-compose.yml](https://github.com/usetrmnl/larapaper/blob/main/docker/prod/docker-compose.yml).

For production, generate an application key and set it in your environment:

```bash
php artisan key:generate --show
```

Set `APP_KEY=` in your environment (should start with prefix `base64`). The first account can always be created. Further signup needs `MULTIUSER_REGISTRATION_ENABLED=1` (see [Environment variables](./environment-variables)).

### Backup database

```bash
docker ps   # find the LaraPaper container id
docker cp {{CONTAINER_ID}}:/var/www/html/database/storage/database.sqlite database_backup.sqlite
```

### Update

```bash
docker compose pull
docker compose down
docker compose up -d
```

## Other hosting

| Option | Notes |
| --- | --- |
| **VPS + Dokploy** | [Template search](https://templates.dokploy.com/?q=trmnl+byos+laravel) for quick deploy without manual Docker setup. |
| **PikaPods** | Vote for a template: [feedback.pikapods.com](https://feedback.pikapods.com/posts/842/add-app-trmnl-byos-laravel) |
| **Home Assistant** | [LaraPaper (BYOS) add-on](/getting-started/home-assistant). Repository: [usetrmnl/trmnl-home-assistant](https://github.com/usetrmnl/trmnl-home-assistant). |
| **Umbrel** | Community store: [umbrel-store](https://github.com/bnussbau/umbrel-store) |
| **Laravel Forge / bare metal** | PHP 8.4+, Nginx or Apache, see [Requirements](/getting-started/requirements). |

## Serving under a sub-path

To serve LaraPaper under a path such as `https://example.com/larapaper/`, have the reverse proxy
strip the path and send it in an `X-Forwarded-Prefix` header, and add the proxy to
`TRUSTED_PROXIES`. Links, redirects, assets and screen images then include the path. Nginx example:

```nginx
location /larapaper/ {
    proxy_pass http://127.0.0.1:4567/;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-Prefix /larapaper;
}
```

## Special functions behind Nginx

Devices ask for a special function (a button double-click, a tap on the left of the TRMNL X touch
bar) in a `special_function` header. Nginx drops headers with underscores by default. The Docker
image allows them; if you run your own Nginx, also as a reverse proxy, add this to its `http` or
`server` block:

```nginx
underscores_in_headers on;
```

## First login

- **Local:** open `http://localhost:4567` and sign in with `admin@example.com` / `admin@example.com` (after seeding).
- **Production:** register the first account. Further signup stays closed unless `MULTIUSER_REGISTRATION_ENABLED=1`. Only enable that for trusted users (family, friends), since there is no full isolation between users. It also disables user-authored Blade unless `INSECURE_BLADE_ALLOW_PHP_EXECUTION=1`, which allows any registered user to execute PHP as the web server user.
- **OpenID Connect:** optional. See [Authentication](./authentication).
