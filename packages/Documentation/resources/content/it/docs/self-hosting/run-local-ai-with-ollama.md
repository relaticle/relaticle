---
title: Usa Rela con un modello locale in Ollama
description: Esegui Rela sul tuo hardware con un modello in Ollama o in un altro server compatibile con OpenAI, senza un provider IA cloud né crediti IA.
order: 2
updated: "2026-12-20"
related: [docs/self-hosting/overview, help/ai-assistant/choose-an-ai-model, help/ai-assistant/approve-what-the-assistant-changes]
source: e1ea427ce30a
---

Scarica in Ollama un modello che supporta il tool calling, poi imposta `OLLAMA_MODEL` e `OLLAMA_BASE_URL` nel `.env` della tua installazione self-hosted per eseguire su quel modello Rela, l'assistente IA integrato. Ogni risposta gira così sul tuo server, non usa crediti IA e si interrompe dopo {{ fact:chat.reply_timeout }} secondi.

Questa pagina riguarda un'[installazione self-hosted](/it/developers/self-hosting). Relaticle Cloud offre modelli propri, elencati in [Scegli il modello IA che usa Rela](/it/help/ai-assistant/choose-an-ai-model).

## Collega Ollama

::::steps
1. Installa [Ollama](https://ollama.com) sul server, o su un'altra macchina che il server riesce a raggiungere, e scarica un modello:

   ```bash
   ollama pull qwen3:14b
   ```

2. Rendilo raggiungibile dai container. Ollama ascolta solo su `127.0.0.1:11434`, un indirizzo che un container non può raggiungere. Su Linux, esegui `sudo systemctl edit ollama.service`, aggiungi queste righe, poi esegui `sudo systemctl restart ollama`:

   ```ini
   [Service]
   Environment="OLLAMA_HOST=0.0.0.0:11434"
   Environment="OLLAMA_CONTEXT_LENGTH=32768"
   ```

   Tieni la porta 11434 chiusa verso internet con il tuo firewall.

3. Aggiungi il modello al `.env` accanto a `compose.yml`. `host.docker.internal` è l'host Docker, e `compose.yml` lo mappa per i container `app` e `horizon`:

   ```bash
   OLLAMA_BASE_URL=http://host.docker.internal:11434
   OLLAMA_MODEL=qwen3:14b
   ```

4. Riavvia con `docker compose up -d`. `compose.yml` passa già entrambe le variabili, quindi non serve alcun override.
5. Verifica che il container raggiunga Ollama e che Ollama accetti la richiesta di Rela:

   ```bash
   docker compose exec horizon curl -s http://host.docker.internal:11434/api/tags
   docker compose exec horizon php artisan chat:models --probe=ollama
   ```

   La verifica stampa `qwen3:14b: accepted by ollama`. `model 'qwen3:14b' not found` significa che il modello non è stato scaricato. `Could not connect to AI provider [ollama].` significa che l'indirizzo non risponde. `Timed out after 120s waiting for [ollama] to respond.` significa che il modello non ha finito di caricare o leggere il prompt entro 120 secondi; precarica il modello o riprova quando è già in memoria.

6. In Rela, apri il selettore dei modelli e scegli `qwen3:14b`. Il selettore mostra un modello locale con il suo tag. Se non hai impostato la chiave di nessun provider cloud, anche **Auto** lo usa.
::::

## Offri più modelli

Per offrire più di un modello locale, punta `SELF_HOSTED_AI_URL` a un endpoint compatibile con OpenAI ed elenca i tag dei modelli. Ollama ne espone uno su `/v1`:

```bash
SELF_HOSTED_AI_URL=http://host.docker.internal:11434/v1
SELF_HOSTED_AI_MODELS=qwen3:14b,llama3.1:70b
SELF_HOSTED_AI_KEY=
```

Ogni tag compare come opzione separata nel selettore dei modelli. Verificane uno con `chat:models --probe=selfhosted:qwen3:14b`. `SELF_HOSTED_AI_KEY` resta vuota, a meno che il server non chieda una chiave.

Rela invia queste richieste all'endpoint `/v1/responses` del server, nel formato della Responses API di OpenAI. Un altro server, come vLLM, funziona solo se espone quell'endpoint, quindi verificalo prima di farci affidamento. Puoi impostare `OLLAMA_MODEL` e `SELF_HOSTED_AI_*` insieme.

## Scegli un modello

Rela cerca, crea e aggiorna i record chiamando degli strumenti, quindi scegli un modello pensato per il tool calling, come `qwen3:14b`. Ogni modifica attende comunque la tua approvazione su una card. Un modello che dichiara una modifica mai proposta, quindi, non salva nulla.

La verifica controlla che il server accetti una richiesta con tutti gli strumenti che Rela può chiamare. Non dimostra che il modello li usi bene, quindi prova alcune richieste reali prima che il tuo team ci faccia affidamento. Relaticle ricorda una verifica riuscita, e una verifica successiva non si accorge di un server che ha smesso di rispondere. La riga con `curl` del passaggio 5 invece sì.

Ogni richiesta contiene gli strumenti e le istruzioni di Rela, circa 26.000 token in uno spazio di lavoro con attributi personalizzati. Ollama sceglie la lunghezza del contesto in base alla memoria della GPU, e un contesto corto tronca la richiesta. Imposta quindi `OLLAMA_CONTEXT_LENGTH` a `32768` o più. Caricare il modello e leggere la prima richiesta rendono più lenta la prima risposta, mentre le risposte successive riusano la cache dei prompt di Ollama. Per impostazione predefinita Ollama scarica un modello dalla memoria dopo 5 minuti di inattività.

I modelli che "ragionano", come `qwen3`, spendono parte del limite di {{ fact:chat.reply_timeout }} secondi a riflettere prima di chiamare uno strumento o rispondere, quindi una richiesta in più passaggi può andare in timeout su hardware più lento. Una GPU più veloce, un modello più piccolo o un modello senza ragionamento con tool calling come `qwen2.5:7b` mantiene le risposte entro il limite.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Tempo di risposta | {{ fact:chat.reply_timeout }} secondi. Poi la risposta si interrompe, e il tuo messaggio resta con una nota che indica il limite raggiunto |
| Messaggi | `CHAT_RATE_LIMIT_PER_MINUTE` per spazio di lavoro, 60 al minuto per impostazione predefinita. `0` lo rimuove |
| Crediti IA | Nessuno in un'installazione self-hosted |
| Modifiche | Relaticle chiede alle API di Claude e GPT una sola chiamata a uno strumento alla volta. Un modello locale non ha questa opzione e segue solo le istruzioni di Rela. Ogni modifica attende comunque la tua approvazione su una card |
| Ricerca web | Solo con un modello Claude o GPT, mai con uno locale |
| Modelli | `OLLAMA_MODEL` ne aggiunge uno. `SELF_HOSTED_AI_MODELS` ne aggiunge quanti ne elenchi |
| Relaticle Cloud | I modelli locali sono disponibili solo per le installazioni self-hosted |
