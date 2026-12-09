---
title: Rispettare i limiti di frequenza dell'API REST
description: L'API REST limita le richieste che uno spazio di lavoro e ogni token possono fare in un minuto. Oltre un limite risponde 429 con un header Retry-After.
order: 3
updated: "2026-12-04"
related: [docs/rest-api/errors, docs/rest-api/pagination, docs/rest-api/authentication]
source: 98e80d547fe7
---

Ogni spazio di lavoro può fare {{ fact:api.workspace_limit }} richieste all'API REST al minuto, e ogni token {{ fact:api.read_limit }} letture e {{ fact:api.write_limit }} scritture, con limiti più alti sui piani superiori di Relaticle Cloud. Oltre un limite l'API risponde `429` con un header `Retry-After` che indica i secondi da attendere.

## Limiti al minuto

{{ fact:api.limits }}

Ogni richiesta conta su due dei tre contatori: il contatore dello spazio di lavoro e uno dei contatori del suo token. Il contatore dello spazio di lavoro somma tutti i token dello spazio di lavoro. Ogni token ha un contatore di lettura per le richieste `GET` e gli endpoint di filtro `POST /v1/{resource}/query`, e un contatore di scrittura per ogni altra `POST` e per ogni `PUT`, `PATCH` e `DELETE`. Conta ogni richiesta che supera i controlli su token e spazio di lavoro, anche una che non supera la validazione. Un token che ha esaurito le scritture può ancora leggere finché lo spazio di lavoro ha richieste disponibili.

## Leggi gli header

Ogni risposta a una richiesta che supera quei controlli riporta un contatore:

```
x-ratelimit-limit: 300
x-ratelimit-remaining: 299
```

Gli header mostrano il contatore con meno richieste rimaste. Di solito è il contatore di lettura o di scrittura del token, e quello dello spazio di lavoro quando altri token ne hanno usato gran parte.

## Gestisci un 429

Una richiesta oltre un limite restituisce:

```
HTTP/2 429
retry-after: 23
x-ratelimit-limit: 60
x-ratelimit-remaining: 0
x-ratelimit-reset: 1796382857

{"message": "Too Many Attempts."}
```

::::steps
1. Leggi `Retry-After`, i secondi che mancano all'azzeramento del contatore. `X-RateLimit-Reset` indica lo stesso momento come timestamp Unix.
2. Aspetta quel tempo, poi invia di nuovo la richiesta. Non è stato scritto nulla, quindi una scrittura ripetuta non viene mai eseguita due volte.
3. Distribuisci un lavoro massivo nel tempo invece di riprovare subito. Quando `X-RateLimit-Remaining` si avvicina a `0`, rallenta.
::::

Una query con filtro conta come lettura. Per recuperare molti record con meno richieste, chiedi fino a {{ fact:api.max_page_size }} record per pagina, come spiega [Paginare una lista](/it/developers/rest-api/pagination).

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Finestra | Un minuto, contato per spazio di lavoro e per token |
| Aumentare un limite | Su Relaticle Cloud, un piano con una capacità maggiore aumenta tutti e tre i contatori dello stesso fattore |
| Installazioni self-hosted | La tabella mostra i limiti dell'installazione, uguali per ogni spazio di lavoro |
| Controlli non superati | Una richiesta senza un token valido (`401`) o fuori dallo spazio di lavoro del token (`403`) non viene contata |
| Server MCP | Ha un limite proprio di {{ fact:mcp.limits }} richieste agli strumenti al minuto per ogni utente, più alto sui piani superiori e separato da questi |
| Crediti IA | L'API REST non li consuma mai |
