---
title: Paginare una lista dell'API REST
description: Le liste dell'API REST restituiscono 15 record per pagina, o fino a 100 con per_page. Pagina per numero con page, o con un cursore per un risultato lungo.
order: 5
updated: "2026-12-04"
related: [docs/rest-api/overview, docs/rest-api/rate-limits, docs/rest-api/errors]
source: cc39464c95c3
---

Una lista dell'API REST di aziende, persone, opportunità, attività o note restituisce {{ fact:api.page_size }} record per pagina, a meno che `per_page` non imposti un valore da 1 a {{ fact:api.max_page_size }}. Chiedi la pagina successiva per numero con `page`, oppure invia `cursor=true` e segui `meta.next_cursor` lungo un risultato lungo.

## Pagina per numero

```bash
curl "https://api.relaticle.com/v1/companies?per_page=50&page=2" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

La risposta indica la posizione sotto `meta` e URL già pronti sotto `links`:

| Chiave | Contiene |
|---|---|
| `meta.current_page`, `meta.last_page` | Questa pagina e l'ultima |
| `meta.total` | Il numero di record corrispondenti |
| `meta.per_page`, `meta.from`, `meta.to` | La dimensione della pagina e le posizioni del primo e dell'ultimo record di questa pagina |
| `links.next`, `links.prev` | L'URL della pagina successiva o precedente, oppure `null` |

Fermati quando `links.next` è `null`. Una `page` oltre l'ultima restituisce `200` con una lista `data` vuota.

## Pagina con un cursore

Un cursore tiene il segno della tua posizione nella lista, quindi un record aggiunto mentre scorri le pagine non sposta mai la pagina successiva. Usalo per leggere un intero spazio di lavoro, ad esempio per una sincronizzazione.

::::steps
1. Invia `cursor=true` per la prima pagina: `GET /v1/companies?per_page=100&cursor=true`.
2. Leggi `meta.next_cursor` nella risposta.
3. Invia la stessa richiesta con `cursor` impostato su quel valore. `links.next` contiene lo stesso URL.
4. Fermati quando `meta.next_cursor` è `null`.
::::

Una risposta con cursore non ha `total`, `current_page` né `last_page`. Ordina per `name` (`title` per attività e note), `created_at` o `updated_at`, e per impostazione predefinita per `created_at` decrescente.

## Pagina una query con filtro

Il corpo di `POST /v1/{resource}/query` accetta `per_page`, `page` e `cursor` come la query string. Per recuperare la pagina successiva, invia di nuovo lo stesso corpo con la `page` successiva, oppure con `cursor` impostato su `meta.next_cursor`. Gli URL in `links` di una query non si possono recuperare con `GET`, quindi pagina una query inviando di nuovo il corpo.

```json
{"filter": {"name": {"$contains": "North"}}, "per_page": 100, "cursor": true}
```

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Dimensione della pagina | `per_page` da 1 a {{ fact:api.max_page_size }}. Un numero fuori da questo intervallo restituisce `422` |
| `page` e `cursor` insieme | `422`. Invia l'uno o l'altro |
| Un cursore illeggibile | `422`. Invia `true`, oppure un `next_cursor` della pagina precedente |
| Un cursore con ordinamento per attributo personalizzato | `400`. Ordina per un attributo personalizzato solo con `page` |
| Un cursore di un altro ordinamento | Può restituire `422`. Mantieni lo stesso `sort` per ogni pagina |
| Numero di pagina | Fino a {{ fact:api.max_page }}. Una `page` più alta restituisce `422` |
| Lista degli attributi personalizzati | `GET /v1/custom-attributes` accetta `page` e `per_page`, ma nessun cursore |
| Richieste | Ogni pagina conta come una lettura sui [limiti di frequenza](/it/developers/rest-api/rate-limits) |
