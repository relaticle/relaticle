---
title: Run Rela on a local model with Ollama
description: Run Rela on your own hardware with a model in Ollama or another OpenAI-compatible server, without a cloud AI provider or AI credits.
order: 2
updated: "2026-12-20"
related: [docs/self-hosting/overview, help/ai-assistant/choose-an-ai-model, help/ai-assistant/approve-what-the-assistant-changes]
---

Pull a tool-calling model in Ollama, then set `OLLAMA_MODEL` and `OLLAMA_BASE_URL` in your self-hosted install's `.env` to run Rela, the built-in AI assistant, on it. Each reply then runs on your server, uses no AI credits and stops after {{ fact:chat.reply_timeout }} seconds.

This page is for a [self-hosted install](/developers/self-hosting). Relaticle Cloud offers its own models, as [Choose the AI model Rela uses](/help/ai-assistant/choose-an-ai-model) lists.

## Connect Ollama

::::steps
1. Install [Ollama](https://ollama.com) on the server, or on another machine the server can reach, and pull a model:

   ```bash
   ollama pull qwen3:14b
   ```

2. Let the containers reach it. Ollama listens on `127.0.0.1:11434` only, which a container cannot reach. On Linux, run `sudo systemctl edit ollama.service`, add these lines, then `sudo systemctl restart ollama`:

   ```ini
   [Service]
   Environment="OLLAMA_HOST=0.0.0.0:11434"
   Environment="OLLAMA_CONTEXT_LENGTH=32768"
   ```

   Keep port 11434 closed to the internet with your firewall.

3. Add the model to the `.env` next to `compose.yml`. `host.docker.internal` is the Docker host, and `compose.yml` maps it for the `app` and `horizon` containers:

   ```bash
   OLLAMA_BASE_URL=http://host.docker.internal:11434
   OLLAMA_MODEL=qwen3:14b
   ```

4. Restart with `docker compose up -d`. `compose.yml` already passes both variables, so no override is needed.
5. Check that the container reaches Ollama and that Ollama accepts Rela's request:

   ```bash
   docker compose exec horizon curl -s http://host.docker.internal:11434/api/tags
   docker compose exec horizon php artisan chat:models --probe=ollama
   ```

   The probe prints `qwen3:14b: accepted by ollama`. `model 'qwen3:14b' not found` means the model is not pulled. `Could not connect to AI provider [ollama].` means the address does not answer. `Timed out after 120s waiting for [ollama] to respond.` means the model did not finish loading or reading the prompt within 120 seconds, so warm the model first or retry once it is in memory.

6. In Rela, open the model picker and choose `qwen3:14b`. The picker shows a local model by its tag. With no cloud provider key set, **Auto** uses it too.
::::

## Serve several models

To offer more than one local model, point `SELF_HOSTED_AI_URL` at an OpenAI-compatible endpoint and list the model tags. Ollama serves one at `/v1`:

```bash
SELF_HOSTED_AI_URL=http://host.docker.internal:11434/v1
SELF_HOSTED_AI_MODELS=qwen3:14b,llama3.1:70b
SELF_HOSTED_AI_KEY=
```

Each tag becomes its own entry in the model picker. Probe one with `chat:models --probe=selfhosted:qwen3:14b`. `SELF_HOSTED_AI_KEY` stays empty unless the server asks for a key.

Rela sends these requests to the server's `/v1/responses` endpoint, in the format of OpenAI's Responses API. Another server, such as vLLM, works only if it serves that endpoint, so probe it before you rely on it. You can set `OLLAMA_MODEL` and `SELF_HOSTED_AI_*` together.

## Choose a model

Rela searches, creates and updates records by calling tools, so pick a model built for tool calling, such as `qwen3:14b`. Every change still waits for your approval on a card, so a model that claims a change it never proposed saves nothing.

The probe checks that the server accepts a request carrying every tool Rela can call. It does not prove the model uses them well, so try a few real requests before your team relies on it. Relaticle remembers a probe that passed, and a later probe does not notice a server that stopped. The `curl` line in step 5 does.

Each request carries Rela's tools and instructions, about 26,000 tokens on a workspace with custom attributes. Ollama picks its context length from the GPU's memory, and a short one cuts the request off, so set `OLLAMA_CONTEXT_LENGTH` to `32768` or more. Loading the model and reading the first request make the first reply slower, and later replies reuse Ollama's prompt cache. By default Ollama unloads a model after 5 idle minutes.

"Thinking" models such as `qwen3` spend part of the {{ fact:chat.reply_timeout }}-second limit reasoning before they call a tool or reply, so a multi-step request can time out on slower hardware. A faster GPU, a smaller model or a non-thinking tool-calling model such as `qwen2.5:7b` keeps replies within the limit.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Reply time | {{ fact:chat.reply_timeout }} seconds. Then the reply stops, and your message stays with a note that it hit the limit |
| Messages | `CHAT_RATE_LIMIT_PER_MINUTE` per workspace, 60 a minute by default. `0` removes it |
| AI credits | None on a self-hosted install |
| Changes | Relaticle asks the Claude and GPT APIs for one tool call at a time. A local model has no such switch and follows Rela's instructions only. Every change still waits for your approval on a card |
| Web search | Only with a Claude or GPT model, never a local one |
| Models | `OLLAMA_MODEL` adds one. `SELF_HOSTED_AI_MODELS` adds as many as you list |
| Relaticle Cloud | Local models are for self-hosted installs only |
