---
title: REST-API-Fehler behandeln
description: Jeder Fehler der REST-API liefert JSON mit einer message, ein 422 zusätzlich ein errors-Objekt pro Feld. Was jeder Statuscode bedeutet und wie Sie ihn beheben.
order: 4
updated: "2026-12-24"
related: [docs/rest-api/rate-limits, docs/rest-api/authentication, docs/rest-api/overview]
source: 85f24c35e666
---

Jeder Fehler der REST-API liefert einen JSON-Body mit einer `message`, die sagt, was schiefging. Eine gescheiterte Validierung liefert `422` und fügt ein `errors`-Objekt hinzu, dessen Schlüssel das zu korrigierende Feld oder den Pfad im Filter nennen.

## Einen Fehler behandeln

::::steps
1. Verzweigen Sie nach dem HTTP-Status. Die Tabelle [Statuscodes](#statuscodes) nennt, was jeder bedeutet und was zu tun ist.
2. Lesen Sie bei `422` jeden Schlüssel unter `errors`, korrigieren Sie das genannte Feld oder den genannten Filterpfad und senden Sie die Anfrage erneut.
3. Warten Sie bei `429` die Sekunden aus dem Header `Retry-After` ab und senden Sie dieselbe Anfrage dann erneut.
::::

## Der Fehler-Body

Die meisten Fehler tragen nur eine Meldung, wie dieser `403` für ein Token ohne die Berechtigung:

```json
{"message": "Invalid ability provided."}
```

Ein `422` fügt `errors` hinzu. Jeder Schlüssel nennt ein Feld oder den Pfad in einem Filter und listet seine Meldungen:

```json
{
  "message": "The per page field must not be greater than 100.",
  "errors": {
    "per_page": ["The per page field must not be greater than 100."]
  }
}
```

Lesen Sie `errors`, um eine Anfrage zu korrigieren, und zeigen Sie `message` einem Menschen. Die [API-Referenz](/developers/api) listet die Fehler, die jeder Endpunkt liefern kann.

## Statuscodes

| Status | Bedeutung | Was zu tun ist |
|---|---|---|
| `400` | Ein Name in `sort`, `include` oder `fields`, den der Endpunkt nicht annimmt. Die Meldung listet die erlaubten Namen | Nehmen Sie einen Namen aus der Meldung |
| `401` | Kein Token, oder ein falsches, abgelaufenes oder gelöschtes: `Unauthenticated.` | Senden Sie ein gültiges Token. Siehe [REST-API-Anfragen authentifizieren](/de/developers/rest-api/authentication) |
| `402` | Nur Relaticle Cloud: Der Arbeitsbereich ist pausiert, oder ein Sequenz-Endpunkt wurde ohne bezahlten Tarif aufgerufen. Der Body enthält zusätzlich einen Code unter `error` und eine `upgrade_url` | Abonnieren Sie den Arbeitsbereich und wiederholen Sie die Anfrage |
| `403` | Dem Token fehlt die Berechtigung für die Methode, sein Mitglied hat den Arbeitsbereich verlassen, oder die Rolle darf diese Änderung nicht vornehmen | Erstellen Sie ein Token mit der Berechtigung, oder fragen Sie einen Administrator nach Ihrer Rolle |
| `404` | Kein Eintrag mit dieser ID im Arbeitsbereich des Tokens, oder kein solcher Endpunkt | Prüfen Sie die ID und den Pfad |
| `409` | Ein Upsert hat mehr als einen Eintrag gefunden. Der Body listet bis zu {{ fact:api.upsert_match_limit }} IDs unter `matches`, und nichts wurde geschrieben | Führen Sie die Duplikate zusammen und wiederholen Sie die Anfrage |
| `413` | Ein Abfrage-Body über {{ fact:api.query_body_limit }} | Teilen Sie den Filter auf mehrere Anfragen auf |
| `422` | Die Anfrage hat die Validierung nicht bestanden. `errors` nennt jedes zu korrigierende Feld | Korrigieren Sie die genannten Felder |
| `429` | Ein Ratenlimit wurde erreicht | Warten Sie die Sekunden aus `Retry-After`. Siehe [Die Ratenlimits der REST-API einhalten](/de/developers/rest-api/rate-limits) |

## Filterfehler

Ein Filterfehler ist ein `422`, dessen Schlüssel der Pfad des zu korrigierenden Teils ist. Ein unbekannter Filtername ist ein Beispiel dafür. Dieses Beispiel stammt aus einer Unternehmensliste, und die Meldung listet die Namen, die Sie verwenden können:

```json
{
  "message": "Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not.",
  "errors": {
    "filter.stage": ["Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not."]
  }
}
```

Auch diese Anfragen liefern `422`:

- Ein Datumsoperand, der weder `YYYY-MM-DD` noch ein ISO-8601-Datum mit Uhrzeit ist.
- Ein leerer Operand, etwa `{"$contains": "   "}`. Mit `$is_empty` finden Sie Einträge ohne Wert.
- Ein Abfrage-Body, der kein JSON-Objekt ist. Das gilt für abgeschnittenes JSON, einen einzelnen String oder eine einzelne Zahl und einen Body ohne den Content-Type `application/json`. Ein leerer Body und die leere Liste `[]` zählen als kein Filter.
- Ein Schlüssel im Abfrage-Body, den der Endpunkt nicht annimmt. Die Meldung listet die akzeptierten Schlüssel.
- Ein flacher Filter der früheren API, etwa `filter[company_id]` oder `filter[assignee_ids]`. Die Meldung nennt den Ersatz, etwa `company_id was replaced. Use company (or companies) with $in.`

Eine Sortierung mit `sort` nach einem benutzerdefinierten Attribut mit einer Liste von Werten, etwa E-Mail, Telefon, Link oder Tags, liefert `400`, wie jede andere Sortierung, die der Endpunkt nicht annimmt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Sprache | Übersetzte Meldungen nutzen die Standardsprache der Installation, nicht die des Mitglieds. Manche Meldungen sind immer auf Englisch. Relaticle Cloud antwortet auf Englisch |
| Fehlercodes | Kein maschinenlesbarer Code pro Fehler, außer `workspace_subscription_required` bei `402`. Werten Sie den Status und die Schlüssel von `errors` aus |
