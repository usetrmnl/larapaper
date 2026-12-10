---
title: AI Assistant
description: Chat with an assistant that builds recipes and manages playlists, using the AI provider and model you choose.
---

# AI Assistant

The AI Assistant is a chat inside LaraPaper. It can list, create, check, update and render your **recipes**, install recipes from the catalog, and manage the playlists of your devices. It uses the same tools as the [MCP Server](/lab/mcp), so you don't need an external AI client. It loads the TRMNL framework skill before it writes markup.

A tool that only reads data runs straight away. A tool that changes data, such as editing markup, deleting a recipe or changing a playlist, waits until you click **Approve** or **Reject** in the chat.

LaraPaper does not include a model. You connect it to an AI provider (OpenRouter by default) with your own API key, or to a model you host yourself.

## Enable

1. Sign in as the **first user**.
2. Go to **Settings → Lab** and turn on **AI Assistant**.
3. [Configure a provider](#configure-a-provider) in `.env`.

An **Assistant** item then appears in the header menu (`/assistant`). If the lab flag is off, the assistant pages return **404**.

You can also set `TOGGLE_AI_ASSISTANT=true` instead of using the Lab UI. See [Environment variables](/getting-started/environment-variables).

## Configure a provider

The assistant reads three settings from `.env`:

| Variable | Purpose | Default |
| --- | --- | --- |
| `AI_PROVIDER` | Which provider to use | `openrouter` |
| `AI_MODEL` | Which model to use. Leave it empty for the provider's default | empty |
| Provider key and URL | API key and base URL of the chosen provider (see below) | depends on the provider |

Set `AI_PROVIDER` to one of these names and add the variables for that provider:

| `AI_PROVIDER` | API key | Base URL variable | Default base URL |
| --- | --- | --- | --- |
| `openrouter` | `OPENROUTER_API_KEY` | `OPENROUTER_URL` | `https://openrouter.ai/api/v1` |
| `openai` | `OPENAI_API_KEY` | `OPENAI_URL` | `https://api.openai.com/v1` |
| `anthropic` | `ANTHROPIC_API_KEY` | `ANTHROPIC_URL` | `https://api.anthropic.com/v1` |
| `gemini` | `GEMINI_API_KEY` | `GEMINI_URL` | `https://generativelanguage.googleapis.com/v1beta/` |
| `ollama` | `OLLAMA_API_KEY` (optional) | `OLLAMA_URL` | `http://localhost:11434` |
| `openai-compatible` | `OPENAI_COMPATIBLE_API_KEY` | `OPENAI_COMPATIBLE_URL` | none, required |

`mistral` (`MISTRAL_API_KEY`), `groq` (`GROQ_API_KEY`), `deepseek` (`DEEPSEEK_API_KEY`) and `xai` (`XAI_API_KEY`) only need an API key. `azure` and `bedrock` take more settings: see `config/ai.php` for their variables.

## Choose a model

`AI_MODEL` sets the model the assistant uses. Write the name the provider gives it, for example `openai/gpt-5-mini` on OpenRouter, `gpt-5-mini` on OpenAI or `qwen3.5:4b` on Ollama.

If you leave `AI_MODEL` empty, the assistant uses the provider's default text model. On OpenRouter that is `deepseek/deepseek-v4.1-flash`. The `openai-compatible` provider has no default, so `AI_MODEL` is **required** with it.

The assistant works by calling tools, so pick a model that supports **tool calling** (function calling). Small local models often handle tools poorly. If the assistant stops after one step or answers without using a tool, try a larger model.

## Set a base URL

You only need a base URL when you don't use the provider's public API, for example:

- to send requests through a proxy or gateway, such as LiteLLM or a company endpoint;
- to reach Ollama on another machine;
- to use a local server that speaks the OpenAI API, such as LM Studio, vLLM or llama.cpp. Use the `openai-compatible` provider for these.

The base URL usually ends in `/v1`, without `/chat/completions`.

::: callout warning
In Docker, `localhost` is the LaraPaper container itself, not your computer. To reach a model server on the host, use `http://host.docker.internal:<port>`. On Linux, add `extra_hosts: ["host.docker.internal:host-gateway"]` to the service. To reach another container in the same Compose project, use its service name, for example `http://ollama:11434`.
:::

## Examples

OpenRouter with its default model:

```bash
TOGGLE_AI_ASSISTANT=true
AI_PROVIDER=openrouter
OPENROUTER_API_KEY=sk-or-...
```

OpenAI with a chosen model:

```bash
AI_PROVIDER=openai
AI_MODEL=gpt-5-mini
OPENAI_API_KEY=sk-...
```

Ollama on the Docker host:

```bash
AI_PROVIDER=ollama
AI_MODEL=qwen3.5:9b
OLLAMA_URL=http://host.docker.internal:11434
```

An OpenAI-compatible local server, such as LM Studio:

```bash
AI_PROVIDER=openai-compatible
AI_MODEL=qwen/qwen3.5-9b
OPENAI_COMPATIBLE_URL=http://host.docker.internal:1234/v1
OPENAI_COMPATIBLE_API_KEY=lm-studio
```

After you change `.env`, recreate the container (`docker compose up -d`). On a bare-metal install with cached config, run `php artisan config:clear` or `php artisan config:cache`.

## Troubleshooting

If the chat shows **"The assistant could not respond."**, the provider request failed. The details are in the Laravel log (`storage/logs/laravel.log`). Common causes are a missing or wrong API key, a model name the provider doesn't know, a base URL the container can't reach, and a model without tool support.
