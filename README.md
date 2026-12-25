<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/images/logo-dark.svg" />
    <img src="docs/assets/images/logo-light.svg" alt="LaraPaper" width="420" />
  </picture>
</p>

<p align="center">
  <strong>Self-hosted TRMNL server (BYOS) built with Laravel.</strong><br />
  Manage TRMNL and e-paper displays, import community recipes, run local plugins, and keep your data on your own network.
</p>

<p align="center">
  <a href="https://usetrmnl.github.io/larapaper/"><strong>Documentation</strong></a> ·
  <a href="https://usetrmnl.github.io/larapaper/getting-started/installation/">Quick Start</a> ·
  <a href="https://usetrmnl.github.io/larapaper/getting-started/home-assistant/">Home Assistant App</a> ·
  <a href="https://bnussbau.github.io/trmnl-recipe-catalog/">OSS Recipe Catalog</a> ·
  <a href="https://github.com/usetrmnl/larapaper/issues/47">Community Survey</a>
</p>

<p align="center">
  <a href="https://github.com/usetrmnl/larapaper/actions/workflows/test.yml"><img src="https://github.com/usetrmnl/larapaper/actions/workflows/test.yml/badge.svg" alt="Tests" /></a>
  <a href="https://github.com/usetrmnl/larapaper/blob/main/LICENSE.md"><img src="https://img.shields.io/badge/License-MIT-blue.svg" alt="License: MIT" /></a>
</p>

<p align="center">
  <a href="https://trendshift.io/repositories/22936?utm_source=trendshift-badge&amp;utm_medium=badge&amp;utm_campaign=badge-trendshift-22936" target="_blank" rel="noopener noreferrer"><img src="https://trendshift.io/api/badge/trendshift/repositories/22936/daily?language=PHP" alt="usetrmnl/larapaper | Trendshift" width="250" height="55" /></a>
</p>

With over **700k downloads** and **500+ stars**, LaraPaper is the most popular community-driven BYOS (Bring Your Own Server) for TRMNL. Run it on a Raspberry Pi, NAS, VPS, or as Home Assistant App, to power a single screen in your hallway or an entire fleet of e-paper displays.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="README_byos-screenshot-dark.png" />
    <img src="README_byos-screenshot.png" alt="LaraPaper dashboard" />
  </picture>
</p>

<p align="center">
  👉 <a href="screenshots/SCREENSHOTS.md">More screenshots</a> · <a href="https://usetrmnl.github.io/larapaper/">Explore the full documentation</a>
</p>

## Supported Hardware

LaraPaper ships with **60+ pre-configured device models** synced from the TRMNL Models API ([database/data/models.json](database/data/models.json)) and supports custom Device Models for any resolution or color palette:

- **TRMNL** — TRMNL OG (1-bit, 2-bit, B/W/R/Y), TRMNL X (4-bit), TRMNL Frame
- **DIY & e-Paper Kits** — Seeed Studio TRMNL 7.5" DIY Kit & XIAO 7.5" ePaper Panel, reTerminal E1001 / E1002 (6-color) / E1003 / E1004 & Seeed Sticky, Waveshare (4.26", 5.83", 7.5" B/W, B/W/R, B/W/R/Y), Inkplate (5.2, 6 Plus, 6COLOR, 10, 13 Spectra), Inky Impression (7.3", 13.3"), M5PaperS3, Xteink X3 & X4, custom ESP32 with TRMNL firmware
- **E-Readers & Mobile** — Amazon Kindle (Paperwhite, Voyage, Oasis, Scribe, 2024 — [trmnl-kindle](https://github.com/usetrmnl/larapaper/pull/27)), Kobo (Libra 2, Libra Color, Clara 2E, Sage, Forma, Aura, Glo, Touch — [trmnl-kobo](https://github.com/usetrmnl/trmnl-kobo)), Onyx BOOX (Palma, Poke 5, Go 7, Go 10.3 Lumi, Nova Air C), Nook Simple Touch ([trmnl-nook](https://github.com/usetrmnl/trmnl-nook)), reMarkable 2, KOReader ([trmnl-koreader](https://github.com/usetrmnl/trmnl-koreader)), Android ([trmnl-android](https://github.com/usetrmnl/trmnl-android))
- **Displays & Specialized Panels** — Raspberry Pi HDMI ([trmnl-display](https://github.com/usetrmnl/trmnl-display)) & Touch 2, Generic 16:9 displays, Joan 6 / 6 Pro / 13, TCL NxtPaper 14, Playdate, plus custom Device Models for any screen size or palette

![Devices](README_byos-devices.jpeg)

## What LaraPaper Can Do

### Screens, Recipes & Playlists
- **1,000+ Ready-to-Use Recipes** — Import from the [TRMNL Recipe Catalog](https://trmnl.com/recipes) (1,000+ recipes) or the [OSS Community Catalog](https://bnussbau.github.io/trmnl-recipe-catalog/) (300+ recipes) right inside the web UI, or author your own in **Liquid** or **Laravel Blade**.
- **Native Plugins** — Capture any webpage with the **Screenshot** plugin, push pre-rendered PNG/BMP images via **Image Webhook**, edit screens directly with **Markup**, update via the **Screens API**, or serve screens through a **Display Alias**.
- **Playlists & Mashups** — Create multiple playlists per device with weekday and time-window schedules and combine multiple plugins on one screen using Mashups.

### TRMNL Design Framework
- **Optimized for e-Paper** — Full support for the [TRMNL Design Framework](https://trmnl.com/framework) (including per-recipe version selection and custom asset mirrors). Get pixel typography, responsive layouts, dithering, and built-in Maps and Graphs components, optimized for e-paper displays.

### TRMNL Liquid Templating
- **Battle-Tested Compatibility** — Powered by an optimized Liquid templating engine, tested against the top 100 and 50 most recently published community recipes. It is also available as an open-source package: [bnussbau/trmnl-liquid-laravel](https://github.com/bnussbau/trmnl-liquid-laravel).

### Flexible Data & Transforms
- **Polling, Webhooks & Feeds** — Fetch single or multiple URLs (`GET`/`POST`, JSON, XML/RSS, and iCal calendars) with cached-data fallback on timeout, or push updates via webhooks (`replace`, `deep_merge`, `stream`).
- **Transform ("Serverless") Scripts** — Reshape data or generate dynamic payloads with a transform function before rendering. Run JavaScript locally inside a sandboxed Node.js runtime (`TRANSFORM_PROVIDER=local`), or enable PHP, JavaScript, Python, and Ruby via [byos-transform-runner](https://github.com/bnussbau/byos-transform-runner).

### Device Fleet & Telemetry
- **Auto-Join & Live Diagnostics** — Automatically detect and onboard devices on your local network, and inspect battery voltage, Wi-Fi signal strength, firmware version, temperature/humidity sensors, and device logs.
- **Fine-Grained Device Controls** — Configure sleep windows with custom sleep screens, **Holiday / Pause mode** (up to 30 days with 24-hour battery pings), Device Mirroring, smart image caching, and OTA firmware updates for TRMNL devices.

### Security, Modern UI & AI Lab
- **Clean Web Interface** — Responsive light and dark mode built with Laravel, Livewire, and Flux UI.
- **Auth Safety** — Single-user by default with support for **Passkeys** and Sanctum API tokens.
- **Lab Experiments** — Try upcoming features like the built-in **MCP Server** and more.

## Built for the TRMNL Ecosystem

LaraPaper fits naturally alongside official TRMNL tools and community integrations:

- **`trmnlp` CLI** — Develop and version recipes locally with `trmnlp` and push/pull recipe archives directly against your LaraPaper server.
- **TRMNL Companion** — Compatible with the TRMNL Companion app for pushing webhook data (JSON and MessagePack supported).
- **Home Assistant App** — Available as the official **LaraPaper (BYOS)** Home Assistant app/add-on ([usetrmnl/trmnl-home-assistant](https://github.com/usetrmnl/trmnl-home-assistant)) with Home Assistant ingress and backups, plus compatibility with [homeassistant-trmnl-battery](https://github.com/Beat2er/homeassistant-trmnl-battery).
- **TRMNL Models API & Color Palettes** — Automatically syncs 60+ device models and color palettes (1-bit, 2-bit, 4-bit grayscale, B/W/R/Y, multi-color e-paper) from the TRMNL API, while letting you define custom models and palettes for any display.
- **Hybrid Cloud Proxy** — Proxy the native TRMNL cloud service (requires TRMNL Developer Edition) to combine fast local updates — like a 5-minute morning train monitor — with native TRMNL cloud plugins throughout the day.

## Quick Start & Hosting

LaraPaper runs anywhere Docker is supported — Raspberry Pi, NAS, homelab mini PC, VPS, or container cloud — with **SQLite out of the box** (MySQL and PostgreSQL are also supported).

- **Docker Compose (Recommended)** 
  * Grab [docker/prod/docker-compose.yml](docker/prod/docker-compose.yml), 
  * Optional: set your own `APP_KEY` (`echo "base64:$(openssl rand -base64 32)"`). Without one, the container generates a random key and keeps it in the `database` volume.
  * run `docker compose up -d`. 
  * See the [Hosting guide](https://usetrmnl.github.io/larapaper/getting-started/installation/).
- **Home Assistant App** — Install **LaraPaper (BYOS)** directly inside Home Assistant via [usetrmnl/trmnl-home-assistant](https://github.com/usetrmnl/trmnl-home-assistant). See the [Home Assistant guide](https://usetrmnl.github.io/larapaper/getting-started/home-assistant/).

  [![Add repository to Home Assistant](https://my.home-assistant.io/badges/supervisor_add_addon_repository.svg)](https://my.home-assistant.io/redirect/supervisor_add_addon_repository/?repository_url=https%3A%2F%2Fgithub.com%2Fusetrmnl%2Ftrmnl-home-assistant)
- **Dokploy** — Deploy on a VPS in a few clicks with the [Dokploy template](https://templates.dokploy.com/?q=LaraPaper).
- **Umbrel** — Install via the community [umbrel-store](https://github.com/bnussbau/umbrel-store).
- **Bare Metal & Laravel Forge** — PHP 8.4+ (8.5 recommended), `ext-imagick`, and Puppeteer. See [Requirements](https://usetrmnl.github.io/larapaper/getting-started/requirements/).

## What the Community Says

> "Just came back to LaraPaper after a year, and it's exactly what I needed this time around. I've replaced the TRMNL server with my own and implemented all the local plugins I was after. Thanks for all the work maintaining and improving it!"
> — **Sam C**

> "Thanks for your work on making self-hosting TRMNL a breeze!"
> — **Salt Factory**

> "I use LaraPaper to design my own layouts and connect to local data sources without exposing anything outside the internal network."
> — **@Procsiab**, running an original TRMNL with OpenHAB & Nextcloud

> "Free, self-hosted, open-source, easy to install… Thank you for this brilliant software and active maintenance!"
> — **@fightforlife**, powering 3 repurposed Kindles

> "Just installed LaraPaper at my homelab — nice job on this app, I really appreciate it!"
> — **16tools.com**

> "Thank you for creating the Dokploy Template. It was such a breeze to set it up!"
> — **@hija**

Curious what others are building — or want to share your setup? Check out the [Community Survey (#47)](https://github.com/usetrmnl/larapaper/issues/47).

## Related Open-Source Projects

- [bnussbau/trmnl-liquid-laravel](https://github.com/bnussbau/trmnl-liquid-laravel) — Improved TRMNL Liquid templating engine for Laravel, battle-tested against community recipes.
- [bnussbau/epaper-pipeline-php](https://github.com/bnussbau/epaper-pipeline-php) — Browser rendering and image conversion pipeline with TRMNL Models API support.
- [bnussbau/laravel-trmnl-blade](https://github.com/bnussbau/laravel-trmnl-blade) — Blade components built on top of the TRMNL Design System.
- [bnussbau/trmnl-recipe-catalog](https://github.com/bnussbau/trmnl-recipe-catalog) — Community-driven catalog of public repositories containing `trmnlp`-compatible recipes.
- [bnussbau/byos-transform-runner](https://github.com/bnussbau/byos-transform-runner) — Multi-language sandboxed transform runner (PHP, JS, Python, Ruby).
- [usetrmnl/trmnl-home-assistant](https://github.com/usetrmnl/trmnl-home-assistant) — Official Home Assistant app/add-on repository for LaraPaper.

## Support & Contributing

LaraPaper is maintained voluntarily by [@bnussbau](https://github.com/bnussbau). If LaraPaper powers your displays, consider supporting ongoing development via [GitHub Sponsors](https://github.com/sponsors/bnussbau), [Buy Me a Coffee](https://www.buymeacoffee.com/bnussbau), or purchase a TRMNL device through the [referral link](https://trmnl.com/?ref=laravel-trmnl) and use code `laravel-trmnl` at checkout for a $15 discount.

Contributions are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md) for details.

## Documentation

Full setup guides and reference docs live at **[usetrmnl.github.io/larapaper](https://usetrmnl.github.io/larapaper/)**:

- [Hosting, Backups, Updates & Sub-path Reverse Proxy](https://usetrmnl.github.io/larapaper/getting-started/installation/)
- [Home Assistant App Setup](https://usetrmnl.github.io/larapaper/getting-started/home-assistant/)
- [Connecting Devices (Auto-Join, Manual & Firmware 1.4.6+)](https://usetrmnl.github.io/larapaper/getting-started/connecting-devices/)
- [Environment Variables & Private CAs](https://usetrmnl.github.io/larapaper/getting-started/environment-variables/)
- [Authentication (Passkeys & OIDC)](https://usetrmnl.github.io/larapaper/getting-started/authentication/)
- [Generating Screens (Markup, Blade & API)](https://usetrmnl.github.io/larapaper/usage/generating-screens/)
- [Cloud Proxy (Hybrid Local + Cloud Setup)](https://usetrmnl.github.io/larapaper/usage/cloud-proxy/)
- [Transform ("Serverless") Scripts](https://usetrmnl.github.io/larapaper/usage/transform/)
- [Demo Plugins (`ExampleRecipesSeeder`)](https://usetrmnl.github.io/larapaper/usage/demo-plugins/)
- [Lab & MCP Server](https://usetrmnl.github.io/larapaper/lab/)
- [Local Development, Docker & Devcontainer](https://usetrmnl.github.io/larapaper/development/local-setup/)

## License

[MIT](LICENSE.md)
