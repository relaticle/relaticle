---
title: Leggere e scrivere record del CRM con l'API REST
description: L'API REST di Relaticle legge e scrive aziende, persone, opportunità, attività e note di uno spazio di lavoro. Ogni richiesta invia un token di accesso.
order: 1
updated: "2026-12-25"
related: [docs/rest-api/authentication, docs/rest-api/pagination, docs/mcp/overview]
source: 27f72f65b695
---

L'API REST di Relaticle su `https://api.relaticle.com/v1` legge, crea, aggiorna ed elimina le aziende, le persone, le opportunità, le attività e le note di uno spazio di lavoro. Autentica le tue richieste con un token di accesso personale.

Il [riferimento API](/developers/api) elenca ogni endpoint, parametro e risposta, e la specifica OpenAPI si trova su [/openapi.json](/openapi.json). Usa l'API per sincronizzare i record con un altro sistema o per creare una tua integrazione. Un agente IA si collega invece tramite il [server MCP](/it/developers/mcp).

## Fai la tua prima richiesta

::::steps
1. Crea un token di accesso personale con l'autorizzazione **Lettura**, come spiega [Autenticare le richieste all'API REST](/it/developers/rest-api/authentication).
2. Elenca le aziende nello spazio di lavoro del token:

   ```bash
   curl https://api.relaticle.com/v1/companies \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Accept: application/json"
   ```

3. Leggi la risposta. È JSON nel formato [JSON:API](https://jsonapi.org/). `data` contiene le prime {{ fact:api.page_size }} aziende, dalla più recente, ognuna con i valori dei suoi attributi personalizzati sotto `custom_attributes`. `meta` e `links` portano alla pagina successiva, come spiega [Paginare una lista](/it/developers/rest-api/pagination).
::::

## URL di base

Relaticle Cloud espone l'API su `https://api.relaticle.com/v1`. Un'installazione self-hosted la espone su `{APP_URL}/api/v1`, oppure su un dominio dedicato quando `API_DOMAIN` è impostato.

## Risorse

| Risorsa | Percorso |
|---|---|
| Aziende | `/v1/companies` |
| Persone | `/v1/people` |
| Opportunità | `/v1/opportunities` |
| Attività | `/v1/tasks` |
| Note | `/v1/notes` |
| Attributi personalizzati | `/v1/custom-attributes` (sola lettura) |
| Sequenze | `/v1/sequences` per leggere, salvare, pubblicare, copiare e archiviare sequenze di follow-up, `/v1/sequences/runs` per i record iscritti, e `/v1/sequences/{id}/report` per i totali e i tassi di una sequenza. Su Relaticle Cloud richiedono un piano a pagamento. Vedi il [riferimento API](/developers/api) |
| Autenticazione | `/v1/user`, il membro per conto del quale agisce un token. Vedi [Autenticare le richieste all'API REST](/it/developers/rest-api/authentication) |

Ogni risorsa di record supporta elenco (`GET /v1/companies`), creazione (`POST`), lettura (`GET /v1/companies/{id}`), aggiornamento (`PUT` o `PATCH`) ed eliminazione (`DELETE`). Una creazione restituisce `201` con il nuovo record, e un'eliminazione restituisce `204` senza corpo. Scrivi un attributo personalizzato tramite il suo codice dentro `custom_attributes`, come li elenca `GET /v1/custom-attributes`:

```bash
curl https://api.relaticle.com/v1/companies \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "Northwind Logistics", "custom_attributes": {"domains": ["northwind.io"], "icp": true}}'
```

Un attributo di collegamento a record accetta un elenco di ID di record, e l'elenco sostituisce tutti i collegamenti dell'attributo. Invia l'elenco completo. `[]` o `null` rimuove tutti i collegamenti. Alcuni collegamenti permettono a un record di appartenere a un solo altro record. Indicare un record che un altro record ha già restituisce `422` con il nome di quel record. Per spostarlo, invia `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filtra una lista

Gli endpoint di elenco per aziende, persone, opportunità, attività e note accettano un oggetto `filter`. Può combinare campi nativi, attributi personalizzati e record collegati con `$and`, `$or` e `$not`. Il [riferimento MCP](/it/developers/mcp/reference#filtrare-i-record) descrive la grammatica completa, e il server MCP e Rela, l'assistente IA integrato, leggono lo stesso filtro.

`GET /v1/companies?filter[name][$contains]=North` invia un filtro nella query string, come parentesi quadre annidate. La query string trasporta ogni valore come testo, e Relaticle lo converte nel tipo del campo.

Un filtro lungo può superare il limite di lunghezza dell'URL, quindi invialo nel corpo della richiesta. Ognuna delle cinque risorse di record ha un endpoint `query`:

```
POST /v1/companies/query
POST /v1/people/query
POST /v1/opportunities/query
POST /v1/tasks/query
POST /v1/notes/query
```

Il corpo è un oggetto JSON. Accetta `filter`, `sort`, `include`, `fields`, `per_page`, `page` e `cursor`. Ogni chiave è facoltativa, e un oggetto vuoto restituisce la prima pagina di record. `include` è una stringa separata da virgole o una lista di nomi. Una query è una lettura: richiede solo l'autorizzazione **Lettura** e conta sul limite di lettura.

```bash
curl https://api.relaticle.com/v1/opportunities/query \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "filter": {
      "custom_attributes": {"amount": {"$gte": 10000}},
      "company": {"custom_attributes": {"icp": {"$eq": true}}}
    },
    "sort": "-created_at",
    "include": "company",
    "per_page": 25,
    "page": 1
  }'
```

La risposta ha la stessa forma della lista `GET` corrispondente, e `include` aggiunge i record collegati sotto `included`. [Paginare una lista](/it/developers/rest-api/pagination) spiega come recuperare la pagina successiva di una query.

Un operando di data è `YYYY-MM-DD` o una data e ora ISO 8601 come `2026-10-01T09:30:00Z`. Una data e ora con offset, come `2026-10-01T13:00:00+05:00`, viene letta come lo stesso istante in UTC. Una data senza ora copre l'intero giorno UTC.

Un corpo vuoto vale come nessun filtro. Lo stesso vale per `{}` e per una lista vuota `[]`, che è ciò che PHP invia per un array vuoto. Gli spazi intorno a un operando vengono ignorati. Usa `$is_empty` per trovare i record senza un valore.

`sort` accetta un campo nativo o un attributo personalizzato che contiene un solo valore. Anteponi `-` per l'ordine decrescente. I record senza un valore per un attributo personalizzato finiscono in fondo in entrambe le direzioni. [Gestire gli errori dell'API REST](/it/developers/rest-api/errors) elenca cosa restituiscono un filtro, un ordinamento o un corpo non validi.

## Formati dei valori

Relaticle salva alcuni valori degli attributi personalizzati in un'unica forma, comunque li scriva la richiesta. Una lettura restituisce la forma salvata.

| Campo | Salvato come |
|---|---|
| Telefono | E.164, come `+14155550100`. Un interno resta come `;ext=12` |
| Un campo dominio, come i `domains` di un'azienda | Il solo host in minuscolo, senza schema, `www.` o percorso |
| Altri link | L'URL, con l'host in minuscolo |
| Data e ora | L'istante in UTC. `2026-10-01T13:00:00+05:00` viene salvato come 08:00 UTC |

Un numero di telefono richiede il prefisso internazionale. Un numero senza prefisso restituisce `422`.

## Upsert di una persona o di un'azienda

`POST /v1/people/upsert` e `POST /v1/companies/upsert` aggiornano il record che contiene già un valore, o ne creano uno quando nessun record lo contiene. Indica un attributo personalizzato contrassegnato come univoco e il valore da cercare:

```json
{
  "match": {"field": "emails", "value": "grace.okafor@northwind.io"},
  "name": "Grace Okafor"
}
```

Il confronto del valore non distingue maiuscole e minuscole, anche dentro i campi con più valori. Un dominio corrisponde con o senza schema o `www.`. L'API restituisce `201` quando crea un record e `200` quando ne aggiorna uno. Quando più di un record contiene il valore, non scrive nulla e restituisce `409` con fino a {{ fact:api.upsert_match_limit }} degli ID corrispondenti. Un upsert richiede sia l'autorizzazione **Creazione** sia **Aggiornamento**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per token |
| Richieste | {{ fact:api.workspace_limit }} al minuto per spazio di lavoro, e {{ fact:api.read_limit }} letture e {{ fact:api.write_limit }} scritture per token, di più sui piani superiori. Vedi [Rispettare i limiti di frequenza dell'API REST](/it/developers/rest-api/rate-limits) |
| Dimensione della pagina | Da 1 a {{ fact:api.max_page_size }} record, {{ fact:api.page_size }} per impostazione predefinita |
| Corpo della query | {{ fact:api.query_body_limit }} |
| Attributo di collegamento a record | {{ fact:links.max_ids }} ID di record in un valore |
| Attributi personalizzati | Sola lettura. Creali e modificali nell'app |
| Email e riunioni | Nessun endpoint. Le email arrivano agli agenti tramite il [server MCP](/it/developers/mcp) |
| Relaticle Cloud | Funziona per uno spazio di lavoro con un abbonamento o una prova in corso. Uno spazio di lavoro in pausa risponde `402` |
| Crediti IA | Le richieste non ne consumano. Un [testo IA in una sequenza](/it/help/sequences/create-a-sequence#fai-scrivere-allia-una-parte-dellemail) ne usa 1 alla scadenza del suo passaggio, anche quando è stata una richiesta a iscrivere la persona |
| Installazioni self-hosted | L'API è inclusa senza costi |
