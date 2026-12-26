---
title: Gestire gli errori dell'API REST
description: Ogni errore dell'API REST restituisce JSON con un message, e un 422 aggiunge un oggetto errors per campo. Cosa significa ogni codice e come risolverlo.
order: 4
updated: "2026-12-24"
related: [docs/rest-api/rate-limits, docs/rest-api/authentication, docs/rest-api/overview]
source: 85f24c35e666
---

Ogni errore dell'API REST restituisce un corpo JSON con un `message` che spiega cosa è andato storto. Una validazione non riuscita restituisce `422` e aggiunge un oggetto `errors`, con una chiave per ogni campo o percorso del filtro da correggere.

## Gestisci un errore

::::steps
1. Decidi in base allo stato HTTP. La tabella dei [codici di stato](#codici-di-stato) spiega cosa significa ciascuno e cosa fare.
2. Con un `422`, leggi ogni chiave sotto `errors` e correggi il campo o il percorso del filtro che indica, poi invia di nuovo la richiesta.
3. Con un `429`, aspetta i secondi indicati nell'header `Retry-After`, poi invia di nuovo la stessa richiesta.
::::

## Il corpo dell'errore

La maggior parte degli errori contiene solo un messaggio, come questo `403` per un token senza l'autorizzazione:

```json
{"message": "Invalid ability provided."}
```

Un `422` aggiunge `errors`. Ogni chiave indica un campo, o il percorso dentro un filtro, ed elenca i suoi messaggi:

```json
{
  "message": "The per page field must not be greater than 100.",
  "errors": {
    "per_page": ["The per page field must not be greater than 100."]
  }
}
```

Leggi `errors` per correggere una richiesta e mostra `message` a una persona. Il [riferimento API](/developers/api) elenca gli errori che ogni endpoint può restituire.

## Codici di stato

| Stato | Significato | Cosa fare |
|---|---|---|
| `400` | Un nome in `sort`, `include` o `fields` che l'endpoint non accetta. Il messaggio elenca i nomi consentiti | Usa un nome dal messaggio |
| `401` | Nessun token, oppure un token errato, scaduto o eliminato: `Unauthenticated.` | Invia un token valido. Vedi [Autenticare le richieste all'API REST](/it/developers/rest-api/authentication) |
| `402` | Solo Relaticle Cloud. Lo spazio di lavoro è in pausa, oppure un endpoint delle sequenze è stato chiamato senza un piano a pagamento. Il corpo aggiunge un codice `error` e un `upgrade_url` | Attiva un abbonamento per lo spazio di lavoro, poi riprova |
| `403` | Il token non ha l'autorizzazione per il metodo, il suo membro ha lasciato lo spazio di lavoro, oppure il ruolo non consente questa modifica | Crea un token con l'autorizzazione, o chiedi a un amministratore del tuo ruolo |
| `404` | Nessun record con quell'ID nello spazio di lavoro del token, oppure l'endpoint non esiste | Controlla l'ID e il percorso |
| `409` | Un upsert ha trovato più di un record. Il corpo elenca fino a {{ fact:api.upsert_match_limit }} ID sotto `matches`, e non è stato scritto nulla | Unisci i duplicati, poi riprova |
| `413` | Un corpo di query oltre {{ fact:api.query_body_limit }} | Dividi il filtro in più richieste |
| `422` | La richiesta non ha superato la validazione. `errors` indica ogni campo da correggere | Correggi i campi indicati |
| `429` | È stato raggiunto un limite di frequenza | Aspetta i secondi indicati in `Retry-After`. Vedi [Rispettare i limiti di frequenza dell'API REST](/it/developers/rest-api/rate-limits) |

## Errori dei filtri

Un errore di filtro è un `422` con come chiave il percorso della parte da correggere. Un nome di filtro sconosciuto è uno di questi. Questo esempio viene da una lista di aziende, e il messaggio elenca i nomi che puoi usare:

```json
{
  "message": "Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not.",
  "errors": {
    "filter.stage": ["Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not."]
  }
}
```

Anche queste richieste restituiscono `422`:

- Un operando di data che non è né `YYYY-MM-DD` né una data e ora ISO 8601.
- Un operando vuoto, come `{"$contains": "   "}`. Usa `$is_empty` per trovare i record senza un valore.
- Un corpo di query che non è un oggetto JSON. Questo include JSON troncato, una stringa o un numero da soli, e un corpo inviato senza il content type `application/json`. Un corpo vuoto e una lista vuota `[]` valgono come nessun filtro.
- Una chiave nel corpo di query che l'endpoint non accetta. Il messaggio elenca le chiavi accettate.
- Un filtro piatto della vecchia API, come `filter[company_id]` o `filter[assignee_ids]`. Il messaggio indica il sostituto, ad esempio `company_id was replaced. Use company (or companies) with $in.`

Un `sort` su un attributo personalizzato che contiene una lista, come email, telefono, link o tag, restituisce `400`, come qualsiasi altro ordinamento che l'endpoint non accetta.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Lingua | I messaggi tradotti usano la lingua predefinita dell'installazione, non quella del membro. Alcuni messaggi sono sempre in inglese. Relaticle Cloud risponde in inglese |
| Codici di errore | Nessun codice leggibile da una macchina per ogni errore, tranne `workspace_subscription_required` su un `402`. Decidi in base allo stato e alle chiavi di `errors` |
