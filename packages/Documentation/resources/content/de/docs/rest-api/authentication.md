---
title: REST-API-Anfragen authentifizieren
description: Senden Sie bei jeder REST-API-Anfrage ein persönliches Zugriffstoken als Bearer-Token. Es erreicht einen Arbeitsbereich, mit den aktivierten Berechtigungen.
order: 2
updated: "2026-12-06"
related: [docs/rest-api/overview, docs/rest-api/errors, docs/mcp/any-mcp-client]
source: 4a64ad316940
---

Senden Sie bei jeder REST-API-Anfrage ein persönliches Zugriffstoken als `Authorization: Bearer YOUR_TOKEN`. Das Token erreicht den einen Arbeitsbereich, den Sie beim Erstellen gewählt haben, und nur die Endpunkte, die seine Berechtigungen erlauben.

:::who
Jedes Mitglied eines Arbeitsbereichs kann ein Token für ihn erstellen, und das Token handelt mit der Rolle dieses Mitglieds. Das Formular bietet **Erstellen**, **Aktualisieren** und **Löschen** nur einer Rolle an, die Einträge ändern darf. {{ fact:roles.can.records.create }}
:::

## Ein Token erstellen

Dasselbe Token funktioniert für die REST API und den [MCP-Server](/de/developers/mcp).

::::steps
1. Öffnen Sie in Relaticle Ihr Avatar-Menü und wählen Sie **Zugriffstoken**.
2. Geben Sie unter **Zugriffstoken erstellen** einen Namen im Feld **Tokenname** ein und wählen Sie den **Arbeitsbereich**.
3. Wählen Sie einen **Ablauf**. Standard ist **180 Tage**, und **Kein Ablauf** steht ebenfalls zur Wahl.
4. Lassen Sie unter **Berechtigungen** **Lesen** aktiviert und aktivieren Sie **Erstellen**, **Aktualisieren** oder **Löschen** für die Schreibzugriffe Ihrer Integration. Aktivieren Sie **E-Mails lesen**, **E-Mails entwerfen** oder **E-Mails senden** nur für einen MCP-Agenten, der E-Mails bearbeitet.
5. Klicken Sie auf **Erstellen** und kopieren Sie das Token aus dem Fenster **Zugriffstoken**. Relaticle zeigt es nur einmal an.
::::

## Die Authentifizierung testen

Prüfen Sie das Token mit `GET /v1/user`. Die Antwort nennt das Mitglied, als das es handelt:

```bash
curl https://api.relaticle.com/v1/user \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

Ein gültiges Token liefert `200` mit Ihrem Namen und Ihrer E-Mail-Adresse. Ein fehlendes, falsches, abgelaufenes oder gelöschtes Token liefert `401` mit `{"message":"Unauthenticated."}`. Bewahren Sie das Token in einer Umgebungsvariablen oder einem Secret Store auf, nie in Code, den Sie teilen.

## Berechtigungen eines Zugriffstokens

Jeder Endpunkt braucht eine Berechtigung, die meist der HTTP-Methode folgt. Ein Token ohne sie erhält `403` mit `{"message":"Invalid ability provided."}`.

| Berechtigung | Erlaubt |
|---|---|
| **Lesen** | `GET`-Anfragen und die Filter-Endpunkte `POST /v1/{resource}/query` |
| **Erstellen** | `POST`-Anfragen, die einen Eintrag erstellen |
| **Aktualisieren** | `PUT`- und `PATCH`-Anfragen |
| **Löschen** | `DELETE`-Anfragen |

Ein Upsert, `POST /v1/people/upsert` oder `POST /v1/companies/upsert`, braucht **Erstellen** und **Aktualisieren**. Die drei E-Mail-Berechtigungen **E-Mails lesen**, **E-Mails entwerfen** und **E-Mails senden** gelten nur für den [MCP-Server](/de/developers/mcp), weil die REST-API keinen E-Mail-Endpunkt hat.

## Ihre Token verwalten

**Zugriffstoken verwalten** unter dem Formular listet jedes Token mit Arbeitsbereich, Berechtigungen, Ablauf und letzter Verwendung. Jede Zeile hat zwei Schaltflächen:

- Die Schaltfläche mit dem Schloss, **Berechtigungen bearbeiten**, öffnet die Berechtigungen des Tokens. Aktivieren oder deaktivieren Sie sie und klicken Sie auf **Absenden**. Die Änderung gilt ab der nächsten Anfrage.
- Die Schaltfläche zum Löschen und danach **Löschen** in der Bestätigung widerrufen das Token sofort.

Arbeitsbereich und Ablauf eines Tokens lassen sich nicht ändern. Erstellen Sie stattdessen ein neues Token und löschen Sie das alte.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Arbeitsbereiche | Einer pro Token. Ein Mitglied mehrerer Arbeitsbereiche erstellt für jeden ein Token |
| Ablauf | 1 Tag bis 1 Jahr oder kein Ablauf. Standard sind 180 Tage |
| Nur einmal angezeigt | Relaticle speichert nur einen Hash. Ein verlorenes Token wird ersetzt, nicht wiederhergestellt |
| Rolle | Das Token darf nie mehr als Ihre Rolle. Eine Rollenänderung gilt auch für bestehende Token |
| Arbeitsbereich verlassen | Seine Token funktionieren nicht mehr und liefern `403` |
