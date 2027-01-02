---
title: CRM-Einträge per REST-API lesen und schreiben
description: Die REST-API von Relaticle liest und schreibt Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen eines Arbeitsbereichs, mit einem Zugriffstoken.
order: 1
updated: "2026-12-25"
related: [docs/rest-api/authentication, docs/rest-api/pagination, docs/mcp/overview]
source: 27f72f65b695
---

Die REST-API von Relaticle unter `https://api.relaticle.com/v1` liest, erstellt, aktualisiert und löscht die Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen eines Arbeitsbereichs. Authentifizieren Sie Ihre Anfragen mit einem persönlichen Zugriffstoken.

Die [API-Referenz](/developers/api) listet jeden Endpunkt, jeden Parameter und jede Antwort. Die OpenAPI-Spezifikation finden Sie unter [/openapi.json](/openapi.json). Nutzen Sie die API, um Einträge mit einem anderen System abzugleichen oder eine eigene Integration zu bauen. Ein KI-Agent verbindet sich stattdessen über den [MCP-Server](/de/developers/mcp).

## Ihre erste Anfrage

::::steps
1. Erstellen Sie ein persönliches Zugriffstoken mit der Berechtigung **Lesen**, wie [REST-API-Anfragen authentifizieren](/de/developers/rest-api/authentication) beschreibt.
2. Listen Sie die Unternehmen im Arbeitsbereich des Tokens auf:

   ```bash
   curl https://api.relaticle.com/v1/companies \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Accept: application/json"
   ```

3. Lesen Sie die Antwort. Sie ist JSON in der Form von [JSON:API](https://jsonapi.org/). `data` enthält die ersten {{ fact:api.page_size }} Unternehmen, die neuesten zuerst, jedes mit den Werten seiner benutzerdefinierten Attribute unter `custom_attributes`. `meta` und `links` führen zur nächsten Seite, wie [Durch eine Liste blättern](/de/developers/rest-api/pagination) erklärt.
::::

## Basis-URL

Relaticle Cloud stellt die API unter `https://api.relaticle.com/v1` bereit. Eine selbst gehostete Installation stellt sie unter `{APP_URL}/api/v1` bereit, oder auf einer eigenen Domain, wenn `API_DOMAIN` gesetzt ist.

## Ressourcen

| Ressource | Pfad |
|---|---|
| Unternehmen | `/v1/companies` |
| Personen | `/v1/people` |
| Verkaufschancen | `/v1/opportunities` |
| Aufgaben | `/v1/tasks` |
| Notizen | `/v1/notes` |
| Benutzerdefinierte Attribute (Custom Attributes) | `/v1/custom-attributes` (nur lesen) |
| Sequenzen | `/v1/sequences`, um Sequenzen zum Nachfassen zu lesen, zu speichern, zu veröffentlichen, zu kopieren und zu archivieren, `/v1/sequences/runs` für die darin aufgenommenen Einträge und `/v1/sequences/{id}/report` für die Summen und Raten einer Sequenz. In Relaticle Cloud brauchen sie einen bezahlten Tarif. Siehe die [API-Referenz](/developers/api) |
| Authentifizierung | `/v1/user`, das Mitglied, als das ein Token handelt. Siehe [REST-API-Anfragen authentifizieren](/de/developers/rest-api/authentication) |

Jede Eintragsressource unterstützt Auflisten (`GET /v1/companies`), Erstellen (`POST`), Lesen (`GET /v1/companies/{id}`), Aktualisieren (`PUT` oder `PATCH`) und Löschen (`DELETE`). Ein Erstellen liefert `201` mit dem neuen Eintrag, ein Löschen liefert `204` ohne Body. Schreiben Sie ein benutzerdefiniertes Attribut über seinen Code in `custom_attributes`, so wie `GET /v1/custom-attributes` die Codes auflistet:

```bash
curl https://api.relaticle.com/v1/companies \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "Northwind Logistics", "custom_attributes": {"domains": ["northwind.io"], "icp": true}}'
```

Ein Verweis-Attribut nimmt eine Liste von Eintrags-IDs an, und die Liste ersetzt alle Verknüpfungen des Attributs. Senden Sie die ganze Liste. `[]` oder `null` entfernt alle Verknüpfungen. Manche Verknüpfungen erlauben, dass ein Eintrag nur zu einem anderen Eintrag gehört. Ein Eintrag, den schon ein anderer Eintrag hält, liefert `422` mit dem Namen dieses Eintrags. Um den Eintrag zu verschieben, senden Sie `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Eine Liste filtern

Die Listenendpunkte für Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen nehmen ein `filter`-Objekt an. Es kann native Felder, benutzerdefinierte Attribute und verknüpfte Einträge mit `$and`, `$or` und `$not` kombinieren. Die vollständige Grammatik beschreibt die [MCP-Referenz](/de/developers/mcp/reference#einträge-filtern). Der MCP-Server und Rela, der integrierte KI-Assistent, lesen denselben Filter.

`GET /v1/companies?filter[name][$contains]=North` sendet einen Filter im Query-String, als verschachtelte eckige Klammern. Der Query-String übermittelt jeden Wert als Text, und Relaticle wandelt ihn in den Typ des Feldes um.

Ein langer Filter kann das Längenlimit der URL überschreiten. Senden Sie ihn dann im Request-Body. Jede der fünf Eintragsressourcen hat einen `query`-Endpunkt:

```
POST /v1/companies/query
POST /v1/people/query
POST /v1/opportunities/query
POST /v1/tasks/query
POST /v1/notes/query
```

Der Body ist ein JSON-Objekt. Er akzeptiert `filter`, `sort`, `include`, `fields`, `per_page`, `page` und `cursor`. Jeder Schlüssel ist optional, und ein leeres Objekt liefert die erste Seite der Einträge. `include` ist ein kommagetrennter String oder eine Liste von Namen. Eine Abfrage ist ein Lesezugriff: Sie braucht nur die Berechtigung **Lesen** und zählt gegen das Leselimit.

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

Die Antwort hat dieselbe Form wie die passende `GET`-Liste, und `include` fügt die verknüpften Einträge unter `included` hinzu. [Durch eine Liste blättern](/de/developers/rest-api/pagination) erklärt, wie Sie die nächste Seite einer Abfrage abrufen.

Ein Datumsoperand ist `YYYY-MM-DD` oder ein ISO-8601-Datum mit Uhrzeit wie `2026-10-01T09:30:00Z`. Ein Datum mit Uhrzeit und Offset, etwa `2026-10-01T13:00:00+05:00`, wird als derselbe Zeitpunkt in UTC gelesen. Ein Datum ohne Uhrzeit umfasst den ganzen UTC-Tag.

Ein leerer Body zählt als kein Filter. Das gilt auch für `{}` und für die leere Liste `[]`, die PHP für ein leeres Array sendet. Leerzeichen um einen Operanden werden ignoriert. Mit `$is_empty` finden Sie Einträge ohne Wert.

`sort` nimmt ein natives Feld oder ein benutzerdefiniertes Attribut an, das genau einen Wert enthält. Ein vorangestelltes `-` sortiert absteigend. Einträge ohne Wert für ein benutzerdefiniertes Attribut stehen in beiden Richtungen am Ende. [REST-API-Fehler behandeln](/de/developers/rest-api/errors) listet, was ein fehlerhafter Filter, eine fehlerhafte Sortierung oder ein fehlerhafter Body liefert.

## Wertformate

Relaticle speichert einige Werte benutzerdefinierter Attribute in einer einzigen Form, unabhängig davon, wie eine Anfrage sie schreibt. Ein Lesezugriff liefert die gespeicherte Form.

| Feld | Gespeichert als |
|---|---|
| Telefon | E.164, etwa `+14155550100`. Eine Durchwahl bleibt als `;ext=12` erhalten |
| Ein Domainfeld, etwa die `domains` eines Unternehmens | Der reine Host in Kleinbuchstaben, ohne Schema, `www.` und Pfad |
| Andere Links | Die URL, mit dem Host in Kleinbuchstaben |
| Datum und Uhrzeit | Der Zeitpunkt in UTC. `2026-10-01T13:00:00+05:00` wird als 08:00 UTC gespeichert |

Eine Telefonnummer braucht eine Landesvorwahl. Eine Telefonnummer ohne Landesvorwahl liefert `422`.

## Eine Person oder ein Unternehmen per Upsert schreiben

`POST /v1/people/upsert` und `POST /v1/companies/upsert` aktualisieren den Eintrag, der einen Wert bereits enthält, oder erstellen einen, wenn es keinen gibt. Nennen Sie ein benutzerdefiniertes Attribut, das als eindeutig markiert ist, und den gesuchten Wert:

```json
{
  "match": {"field": "emails", "value": "grace.okafor@northwind.io"},
  "name": "Grace Okafor"
}
```

Der Wert passt ohne Rücksicht auf Groß- und Kleinschreibung, auch innerhalb von Feldern mit mehreren Werten. Eine Domain passt mit oder ohne Schema und `www.`. Die API liefert `201`, wenn sie einen Eintrag erstellt, und `200`, wenn sie einen aktualisiert. Enthalten mehrere Einträge den Wert, schreibt sie nichts und liefert `409` mit bis zu {{ fact:api.upsert_match_limit }} der passenden IDs. Ein Upsert braucht die Berechtigungen **Erstellen** und **Aktualisieren**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Arbeitsbereiche | Einer pro Token |
| Anfragen | {{ fact:api.workspace_limit }} pro Minute und Arbeitsbereich, dazu {{ fact:api.read_limit }} Lese- und {{ fact:api.write_limit }} Schreibzugriffe pro Token, mehr bei größeren Tarifen. Siehe [Die Ratenlimits der REST-API einhalten](/de/developers/rest-api/rate-limits) |
| Seitengröße | 1 bis {{ fact:api.max_page_size }} Einträge, standardmäßig {{ fact:api.page_size }} |
| Abfrage-Body | {{ fact:api.query_body_limit }} |
| Verweis-Attribut | {{ fact:links.max_ids }} Eintrags-IDs in einem Wert |
| Benutzerdefinierte Attribute | Nur lesen. Erstellen und ändern Sie sie in der App |
| E-Mails und Meetings | Keine Endpunkte. E-Mails erreichen Agenten über den [MCP-Server](/de/developers/mcp) |
| Relaticle Cloud | Funktioniert für einen Arbeitsbereich mit Abonnement oder laufender Testphase. Ein pausierter Arbeitsbereich antwortet mit `402` |
| KI-Credits | Anfragen verbrauchen keine. Ein [KI-Text in einer Sequenz](/de/help/sequences/create-a-sequence#ki-einen-teil-der-e-mail-schreiben-lassen) verbraucht 1 Credit, wenn sein Schritt fällig ist, auch wenn eine Anfrage die Person aufgenommen hat |
| Selbst gehostete Installationen | Die API ist kostenlos enthalten |
