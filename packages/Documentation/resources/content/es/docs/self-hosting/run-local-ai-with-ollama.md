---
title: Ejecutar Rela con un modelo local en Ollama
description: Ejecute Rela en su propio hardware con un modelo en Ollama u otro servidor compatible con OpenAI, sin un proveedor de IA en la nube ni créditos de IA.
order: 2
updated: "2026-12-20"
related: [docs/self-hosting/overview, help/ai-assistant/choose-an-ai-model, help/ai-assistant/approve-what-the-assistant-changes]
source: e1ea427ce30a
---

Descargue en Ollama un modelo que llame herramientas y defina `OLLAMA_MODEL` y `OLLAMA_BASE_URL` en el `.env` de su instalación autoalojada para ejecutar en él a Rela, el asistente de IA integrado. Cada respuesta corre entonces en su servidor, no consume créditos de IA y se detiene a los {{ fact:chat.reply_timeout }} segundos.

Esta página es para una [instalación autoalojada](/es/developers/self-hosting). Relaticle Cloud ofrece sus propios modelos, que enumera [Elegir el modelo de IA que usa Rela](/es/help/ai-assistant/choose-an-ai-model).

## Conectar Ollama

::::steps
1. Instale [Ollama](https://ollama.com) en el servidor, o en otra máquina a la que el servidor llegue, y descargue un modelo:

   ```bash
   ollama pull qwen3:14b
   ```

2. Haga que los contenedores lleguen a él. Ollama escucha solo en `127.0.0.1:11434`, que un contenedor no alcanza. En Linux, ejecute `sudo systemctl edit ollama.service`, agregue estas líneas y luego ejecute `sudo systemctl restart ollama`:

   ```ini
   [Service]
   Environment="OLLAMA_HOST=0.0.0.0:11434"
   Environment="OLLAMA_CONTEXT_LENGTH=32768"
   ```

   Mantenga el puerto 11434 cerrado a internet con su firewall.

3. Agregue el modelo al `.env` que está junto a `compose.yml`. `host.docker.internal` es el host de Docker, y `compose.yml` lo define para los contenedores `app` y `horizon`:

   ```bash
   OLLAMA_BASE_URL=http://host.docker.internal:11434
   OLLAMA_MODEL=qwen3:14b
   ```

4. Reinicie con `docker compose up -d`. `compose.yml` ya pasa ambas variables, así que no necesita un override.
5. Compruebe que el contenedor llega a Ollama y que Ollama acepta la solicitud de Rela:

   ```bash
   docker compose exec horizon curl -s http://host.docker.internal:11434/api/tags
   docker compose exec horizon php artisan chat:models --probe=ollama
   ```

   La prueba muestra `qwen3:14b: accepted by ollama`. `model 'qwen3:14b' not found` significa que el modelo no está descargado. `Could not connect to AI provider [ollama].` significa que la dirección no responde. `Timed out after 120s waiting for [ollama] to respond.` significa que el modelo no terminó de cargar o leer el prompt en 120 segundos; cargue antes el modelo o vuelva a intentarlo cuando ya esté en memoria.

6. En Rela, abra el selector de modelos y elija `qwen3:14b`. El selector muestra un modelo local por su etiqueta. Si no hay ninguna clave de un proveedor en la nube, **Auto** también lo usa.
::::

## Ofrecer varios modelos

Para ofrecer más de un modelo local, apunte `SELF_HOSTED_AI_URL` a un endpoint compatible con OpenAI y enumere las etiquetas de los modelos. Ollama ofrece uno en `/v1`:

```bash
SELF_HOSTED_AI_URL=http://host.docker.internal:11434/v1
SELF_HOSTED_AI_MODELS=qwen3:14b,llama3.1:70b
SELF_HOSTED_AI_KEY=
```

Cada etiqueta se convierte en una entrada propia del selector de modelos. Pruebe una con `chat:models --probe=selfhosted:qwen3:14b`. `SELF_HOSTED_AI_KEY` queda vacía salvo que el servidor pida una clave.

Rela envía estas solicitudes al endpoint `/v1/responses` del servidor, con el formato de la Responses API de OpenAI. Otro servidor, como vLLM, funciona solo si ofrece ese endpoint, así que pruébelo antes de confiar en él. Puede definir `OLLAMA_MODEL` y `SELF_HOSTED_AI_*` a la vez.

## Elegir un modelo

Rela busca, crea y actualiza registros llamando herramientas, así que elija un modelo hecho para llamar herramientas, como `qwen3:14b`. Cada cambio sigue esperando su aprobación en una tarjeta, así que un modelo que afirma un cambio que nunca propuso no guarda nada.

La prueba comprueba que el servidor acepta una solicitud con todas las herramientas que Rela puede llamar. No demuestra que el modelo las use bien, así que haga algunas solicitudes reales antes de que su equipo dependa de él. Relaticle recuerda una prueba superada, y una prueba posterior no nota un servidor que dejó de responder. La línea con `curl` del paso 5 sí lo nota.

Cada solicitud lleva las herramientas y las instrucciones de Rela, unos 26.000 tokens en un espacio de trabajo con atributos personalizados. Ollama elige su longitud de contexto según la memoria de la GPU, y una corta recorta la solicitud. Por eso, defina `OLLAMA_CONTEXT_LENGTH` en `32768` o más. Cargar el modelo y leer la primera solicitud hacen más lenta la primera respuesta, y las siguientes reutilizan la caché de prompts de Ollama. De forma predeterminada, Ollama descarga de la memoria un modelo tras 5 minutos sin uso.

Los modelos "que piensan", como `qwen3`, consumen parte del límite de {{ fact:chat.reply_timeout }} segundos razonando antes de llamar una herramienta o responder, por lo que una solicitud de varios pasos puede agotar el tiempo en hardware más lento. Una GPU más rápida, un modelo más pequeño o un modelo sin razonamiento compatible con herramientas como `qwen2.5:7b` mantiene las respuestas dentro del límite.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Duración de una respuesta | {{ fact:chat.reply_timeout }} segundos. Luego la respuesta se detiene, y su mensaje queda con una nota de que alcanzó el límite |
| Mensajes | `CHAT_RATE_LIMIT_PER_MINUTE` por espacio de trabajo, 60 por minuto de forma predeterminada. `0` lo quita |
| Créditos de IA | Ninguno en una instalación autoalojada |
| Cambios | Relaticle pide a las API de Claude y GPT una sola llamada a herramienta a la vez. Un modelo local no tiene ese interruptor y solo sigue las instrucciones de Rela. Cada cambio sigue esperando su aprobación en una tarjeta |
| Búsqueda web | Solo con un modelo Claude o GPT, nunca con uno local |
| Modelos | `OLLAMA_MODEL` agrega uno. `SELF_HOSTED_AI_MODELS` agrega todos los que enumere |
| Relaticle Cloud | Los modelos locales son solo para instalaciones autoalojadas |
