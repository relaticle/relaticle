---
title: Autenticare le richieste all'API REST
description: Invia un token di accesso personale come bearer token in ogni richiesta all'API REST. Il token raggiunge uno spazio di lavoro, con le autorizzazioni scelte.
order: 2
updated: "2026-12-06"
related: [docs/rest-api/overview, docs/rest-api/errors, docs/mcp/any-mcp-client]
source: 4a64ad316940
---

Invia un token di accesso personale in ogni richiesta all'API REST come `Authorization: Bearer YOUR_TOKEN`. Il token raggiunge solo lo spazio di lavoro che hai scelto quando l'hai creato, e solo gli endpoint consentiti dalle sue autorizzazioni.

:::who
Ogni membro di uno spazio di lavoro può creare un token per quello spazio, e il token agisce con il ruolo di quel membro. Il modulo offre **Creazione**, **Aggiornamento** ed **Eliminazione** solo a un ruolo che può modificare i record. {{ fact:roles.can.records.create }}
:::

## Crea un token

Lo stesso token funziona per l'API REST e per il [server MCP](/it/developers/mcp).

::::steps
1. In Relaticle, apri il menu del tuo avatar e seleziona **Token di accesso**.
2. In **Crea token di accesso**, inserisci un **Nome del token** e scegli lo **Spazio di lavoro**.
3. Scegli una **Scadenza**. Il valore predefinito è **180 giorni**, ed è disponibile anche **Nessuna scadenza**.
4. In **Autorizzazioni**, lascia selezionata **Lettura** e seleziona **Creazione**, **Aggiornamento** o **Eliminazione** per le scritture che fa la tua integrazione. Seleziona **Lettura email**, **Bozze email** o **Invio email** solo per un agente MCP che gestisce le email.
5. Fai clic su **Crea**, poi copia il token dalla finestra **Token di accesso**. Relaticle lo mostra una sola volta.
::::

## Verifica l'autenticazione

Verifica il token con `GET /v1/user`, che restituisce il membro per conto del quale agisce:

```bash
curl https://api.relaticle.com/v1/user \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

Un token valido restituisce `200` con il tuo nome e la tua email. Un token mancante, errato, scaduto o eliminato restituisce `401` con `{"message":"Unauthenticated."}`. Conserva il token in una variabile d'ambiente o in un archivio di segreti, mai in codice che condividi.

## Autorizzazioni del token di accesso

Ogni endpoint richiede un'autorizzazione, che di solito segue il metodo HTTP. Un token senza quell'autorizzazione riceve `403` con `{"message":"Invalid ability provided."}`.

| Autorizzazione | Consente |
|---|---|
| **Lettura** | Le richieste `GET` e gli endpoint di filtro `POST /v1/{resource}/query` |
| **Creazione** | Le richieste `POST` che creano un record |
| **Aggiornamento** | Le richieste `PUT` e `PATCH` |
| **Eliminazione** | Le richieste `DELETE` |

Un upsert, `POST /v1/people/upsert` o `POST /v1/companies/upsert`, richiede sia **Creazione** sia **Aggiornamento**. Le tre autorizzazioni email, **Lettura email**, **Bozze email** e **Invio email**, valgono solo per il [server MCP](/it/developers/mcp), perché l'API REST non ha endpoint email.

## Gestisci i tuoi token

**Gestisci token di accesso**, sotto il modulo, elenca ogni token con il suo spazio di lavoro, le autorizzazioni, la scadenza e l'ultimo utilizzo. Ogni riga ha due pulsanti:

- Il pulsante con il lucchetto, **Modifica autorizzazioni**, apre le autorizzazioni del token. Selezionale o deselezionale e fai clic su **Invia**. La modifica vale dalla richiesta successiva.
- Il pulsante di eliminazione, seguito da **Elimina** nella conferma, revoca subito il token.

Lo spazio di lavoro e la scadenza di un token non si possono cambiare. Crea invece un nuovo token ed elimina quello vecchio.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per token. Un membro di più spazi di lavoro crea un token per ciascuno |
| Scadenza | Da 1 giorno a 1 anno, oppure nessuna scadenza. Il valore predefinito è 180 giorni |
| Mostrato una volta | Relaticle conserva solo un hash. Un token perso si sostituisce, non si recupera |
| Ruolo | Il token non fa mai più di quanto consente il tuo ruolo. Un cambio di ruolo vale anche per i token esistenti |
| Uscita da uno spazio di lavoro | I suoi token smettono di funzionare con `403` |
