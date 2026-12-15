---
title: Durch eine REST-API-Liste blättern
description: REST-API-Listen liefern standardmäßig 15 Einträge pro Seite und mit per_page bis zu 100. Blättern Sie mit page nach Nummer oder mit einem Cursor.
order: 5
updated: "2026-12-04"
related: [docs/rest-api/overview, docs/rest-api/rate-limits, docs/rest-api/errors]
source: cc39464c95c3
---

Eine REST-API-Liste von Unternehmen, Personen, Verkaufschancen, Aufgaben oder Notizen liefert {{ fact:api.page_size }} Einträge pro Seite, es sei denn, `per_page` setzt 1 bis {{ fact:api.max_page_size }}. Fordern Sie die nächste Seite mit `page` nach Nummer an, oder senden Sie `cursor=true` und folgen Sie `meta.next_cursor` durch ein langes Ergebnis.

## Nach Seitennummer blättern

```bash
curl "https://api.relaticle.com/v1/companies?per_page=50&page=2" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

Die Antwort trägt die Position unter `meta` und fertige URLs unter `links`:

| Schlüssel | Enthält |
|---|---|
| `meta.current_page`, `meta.last_page` | Diese Seite und die letzte |
| `meta.total` | Die Anzahl der passenden Einträge |
| `meta.per_page`, `meta.from`, `meta.to` | Die Seitengröße und die Positionen des ersten und letzten Eintrags dieser Seite |
| `links.next`, `links.prev` | Die URL der nächsten oder vorherigen Seite, oder `null` |

Hören Sie auf, wenn `links.next` `null` ist. Eine `page` hinter der letzten liefert `200` mit einer leeren Liste `data`.

## Mit einem Cursor blättern

Ein Cursor merkt sich Ihre Position in der Liste, daher verschiebt ein Eintrag, der während des Blätterns hinzukommt, die nächste Seite nie. Nutzen Sie ihn, um einen ganzen Arbeitsbereich zu lesen, etwa für einen Abgleich.

::::steps
1. Senden Sie für die erste Seite `cursor=true`: `GET /v1/companies?per_page=100&cursor=true`.
2. Lesen Sie `meta.next_cursor` in der Antwort.
3. Senden Sie dieselbe Anfrage mit `cursor` auf diesen Wert. `links.next` enthält dieselbe URL.
4. Hören Sie auf, wenn `meta.next_cursor` `null` ist.
::::

Eine Cursor-Antwort hat kein `total`, `current_page` oder `last_page`. Sie sortiert nach `name` (bei Aufgaben und Notizen `title`), `created_at` oder `updated_at`, standardmäßig nach `created_at` absteigend.

## Durch eine Filterabfrage blättern

Ein Body für `POST /v1/{resource}/query` nimmt `per_page`, `page` und `cursor` wie der Query-String an. Für die nächste Seite senden Sie denselben Body erneut, mit der nächsten `page` oder mit `cursor` auf `meta.next_cursor`. Die `links`-URLs einer Abfrage lassen sich nicht mit `GET` abrufen. Blättern Sie daher in einer Abfrage, indem Sie den Body erneut senden.

```json
{"filter": {"name": {"$contains": "North"}}, "per_page": 100, "cursor": true}
```

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Seitengröße | `per_page` von 1 bis {{ fact:api.max_page_size }}. Eine Zahl außerhalb liefert `422` |
| `page` und `cursor` zusammen | `422`. Senden Sie das eine oder das andere |
| Ein unlesbarer Cursor | `422`. Senden Sie `true` oder einen `next_cursor` der vorherigen Seite |
| Ein Cursor mit Sortierung nach einem benutzerdefinierten Attribut | `400`. Sortieren Sie nach einem benutzerdefinierten Attribut nur mit `page` |
| Ein Cursor aus einer anderen Sortierung | Kann `422` liefern. Behalten Sie dieselbe `sort` für jede Seite |
| Seitennummer | Bis {{ fact:api.max_page }}. Eine höhere `page` liefert `422` |
| Liste der benutzerdefinierten Attribute | `GET /v1/custom-attributes` nimmt `page` und `per_page` an, aber keinen Cursor |
| Anfragen | Jede Seite zählt als ein Lesezugriff gegen die [Ratenlimits](/de/developers/rest-api/rate-limits) |
