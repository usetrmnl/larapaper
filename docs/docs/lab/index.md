---
title: Lab
description: Experimental LaraPaper features before general availability.
---

# Lab

Lab is where experimental features land before they are generally available. They are **alpha**: they may change, and they can affect system stability.

Open **Settings → Lab** from the beaker item in the user menu. Only the **first user** (user id `1`) can turn lab flags on or off.

## Current experiments

::: card "AI Assistant" icon:sparkles
Chat with an assistant that can list, create, update and render your recipes and manage your playlists. Requires an AI provider API key (OpenRouter by default) or a self-hosted model.
::: button "AI Assistant" /lab/ai-assistant
:::

::: card "MCP Server" icon:bot
Expose a Model Context Protocol server so AI tools can list, create, update, and render your recipes. Requires an MCP API token.
::: button "MCP Server" /lab/mcp
:::

::: card "Pre-render playlist items" icon:image
Refresh the cache of the next playlist item before a device is expected to fetch it, so the image is ready when the device calls.
::: button "Pre-render playlist items" /lab/prerender-playlist-items
:::

::: card "Chromium over a pipe" icon:cable
Start Chromium for local renders over a pipe instead of a WebSocket, so it exits when a render times out instead of running on and holding its memory.
::: button "Chromium over a pipe" /lab/puppeteer-pipe
:::

## Enable a flag

1. Sign in as the first registered user.
2. Go to **Settings → Lab**.
3. Toggle the experiment on.

You can also set lab defaults in `.env` (for example `TOGGLE_AI_ASSISTANT=true`, `TOGGLE_MCP=true`, `TOGGLE_PRERENDER_PLAYLIST_ITEMS=true` or `TOGGLE_PUPPETEER_PIPE=true`). See [Environment variables](/getting-started/environment-variables).
