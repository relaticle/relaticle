---
title: Rela mit lokalem Modell über Ollama betreiben
description: Betreiben Sie Rela auf Ihrer eigenen Hardware mit einem Modell in Ollama oder einem anderen OpenAI-kompatiblen Server, ohne Cloud-Anbieter und KI-Credits.
order: 2
updated: "2026-12-20"
related: [docs/self-hosting/overview, help/ai-assistant/choose-an-ai-model, help/ai-assistant/approve-what-the-assistant-changes]
source: e1ea427ce30a
---

Laden Sie in Ollama ein Modell, das Tools aufrufen kann, und setzen Sie `OLLAMA_MODEL` und `OLLAMA_BASE_URL` in der `.env` Ihrer selbst gehosteten Installation, damit Rela, der integrierte KI-Assistent, darauf läuft. Jede Antwort läuft dann auf Ihrem Server, verbraucht keine KI-Credits und stoppt nach {{ fact:chat.reply_timeout }} Sekunden.

Diese Seite gilt für eine [selbst gehostete Installation](/de/developers/self-hosting). Relaticle Cloud bietet eigene Modelle an, die [Das KI-Modell für Rela auswählen](/de/help/ai-assistant/choose-an-ai-model) auflistet.

## Ollama verbinden

::::steps
1. Installieren Sie [Ollama](https://ollama.com) auf dem Server oder auf einem anderen Rechner, den der Server erreicht, und laden Sie ein Modell:

   ```bash
   ollama pull qwen3:14b
   ```

2. Machen Sie es für die Container erreichbar. Ollama lauscht nur auf `127.0.0.1:11434`, was ein Container nicht erreicht. Führen Sie unter Linux `sudo systemctl edit ollama.service` aus, fügen Sie diese Zeilen hinzu und führen Sie dann `sudo systemctl restart ollama` aus:

   ```ini
   [Service]
   Environment="OLLAMA_HOST=0.0.0.0:11434"
   Environment="OLLAMA_CONTEXT_LENGTH=32768"
   ```

   Halten Sie Port 11434 mit Ihrer Firewall für das Internet geschlossen.

3. Tragen Sie das Modell in die `.env` neben der `compose.yml` ein. `host.docker.internal` ist der Docker-Host, und die `compose.yml` richtet diesen Namen für die Container `app` und `horizon` ein:

   ```bash
   OLLAMA_BASE_URL=http://host.docker.internal:11434
   OLLAMA_MODEL=qwen3:14b
   ```

4. Starten Sie mit `docker compose up -d` neu. Die `compose.yml` übergibt beide Variablen bereits, Sie brauchen also keine Override-Datei.
5. Prüfen Sie, ob der Container Ollama erreicht und ob Ollama die Anfrage von Rela annimmt:

   ```bash
   docker compose exec horizon curl -s http://host.docker.internal:11434/api/tags
   docker compose exec horizon php artisan chat:models --probe=ollama
   ```

   Die Prüfung gibt `qwen3:14b: accepted by ollama` aus. `model 'qwen3:14b' not found` bedeutet, dass das Modell nicht geladen ist. `Could not connect to AI provider [ollama].` bedeutet, dass die Adresse nicht antwortet. `Timed out after 120s waiting for [ollama] to respond.` bedeutet, dass das Modell das Laden oder Lesen des Prompts nicht innerhalb von 120 Sekunden abgeschlossen hat; wärmen Sie das Modell zuerst auf oder wiederholen Sie die Prüfung, sobald es im Speicher liegt.

6. Öffnen Sie in Rela die Modellauswahl und wählen Sie `qwen3:14b`. Die Auswahl zeigt ein lokales Modell unter seinem Tag. Ist kein Schlüssel eines Cloud-Anbieters gesetzt, nutzt auch **Auto** es.
::::

## Mehrere Modelle anbieten

Um mehr als ein lokales Modell anzubieten, richten Sie `SELF_HOSTED_AI_URL` auf einen OpenAI-kompatiblen Endpunkt und listen die Modell-Tags auf. Ollama stellt einen unter `/v1` bereit:

```bash
SELF_HOSTED_AI_URL=http://host.docker.internal:11434/v1
SELF_HOSTED_AI_MODELS=qwen3:14b,llama3.1:70b
SELF_HOSTED_AI_KEY=
```

Jedes Tag wird ein eigener Eintrag in der Modellauswahl. Prüfen Sie eines mit `chat:models --probe=selfhosted:qwen3:14b`. `SELF_HOSTED_AI_KEY` bleibt leer, außer der Server verlangt einen Schlüssel.

Rela sendet diese Anfragen an den Endpunkt `/v1/responses` des Servers, im Format der Responses API von OpenAI. Ein anderer Server, etwa vLLM, funktioniert nur, wenn er diesen Endpunkt anbietet. Prüfen Sie ihn also, bevor Sie sich darauf verlassen. Sie können `OLLAMA_MODEL` und `SELF_HOSTED_AI_*` zusammen setzen.

## Ein Modell wählen

Rela sucht, erstellt und aktualisiert Einträge, indem es Tools aufruft. Wählen Sie also ein Modell, das für Tool-Aufrufe gebaut ist, etwa `qwen3:14b`. Jede Änderung wartet weiter auf Ihre Freigabe auf einer Karte. Ein Modell, das eine nie vorgeschlagene Änderung behauptet, speichert also nichts.

Die Prüfung stellt fest, ob der Server eine Anfrage mit allen Tools annimmt, die Rela aufrufen kann. Sie beweist nicht, dass das Modell sie gut nutzt. Probieren Sie also einige echte Anfragen aus, bevor sich Ihr Team darauf verlässt. Relaticle merkt sich eine bestandene Prüfung, und eine spätere Prüfung bemerkt keinen Server, der inzwischen ausgefallen ist. Die Zeile mit `curl` in Schritt 5 bemerkt es.

Jede Anfrage enthält die Tools und Anweisungen von Rela, in einem Arbeitsbereich mit benutzerdefinierten Attributen etwa 26.000 Tokens. Ollama wählt seine Kontextlänge nach dem Speicher der GPU, und eine kurze schneidet die Anfrage ab. Setzen Sie `OLLAMA_CONTEXT_LENGTH` deshalb auf `32768` oder mehr. Das Laden des Modells und das Lesen der ersten Anfrage machen die erste Antwort langsamer, und spätere Antworten nutzen den Prompt-Cache von Ollama. Standardmäßig entlädt Ollama ein Modell nach 5 Minuten ohne Nutzung.

„Denkende“ Modelle wie `qwen3` verbringen einen Teil der Grenze von {{ fact:chat.reply_timeout }} Sekunden mit Nachdenken, bevor sie ein Tool aufrufen oder antworten, sodass mehrstufige Anfragen auf langsamerer Hardware abbrechen können. Eine schnellere GPU, ein kleineres Modell oder ein nicht denkendes Tool-Calling-Modell wie `qwen2.5:7b` hält Antworten innerhalb des Limits.

## Grenzen und was nicht möglich ist

| Grenze | Detail |
|---|---|
| Antwortdauer | {{ fact:chat.reply_timeout }} Sekunden. Dann stoppt die Antwort, und Ihre Nachricht bleibt mit einem Hinweis auf die Grenze stehen |
| Nachrichten | `CHAT_RATE_LIMIT_PER_MINUTE` pro Arbeitsbereich, standardmäßig 60 pro Minute. `0` hebt die Grenze auf |
| KI-Credits | Keine in einer selbst gehosteten Installation |
| Änderungen | Relaticle fordert bei den APIs von Claude und GPT jeweils nur einen Tool-Aufruf an. Ein lokales Modell hat keinen solchen Schalter und folgt nur den Anweisungen von Rela. Jede Änderung wartet weiter auf Ihre Freigabe auf einer Karte |
| Websuche | Nur mit einem Claude- oder GPT-Modell, nie mit einem lokalen |
| Modelle | `OLLAMA_MODEL` fügt eines hinzu. `SELF_HOSTED_AI_MODELS` fügt so viele hinzu, wie Sie auflisten |
| Relaticle Cloud | Lokale Modelle gibt es nur für selbst gehostete Installationen |
