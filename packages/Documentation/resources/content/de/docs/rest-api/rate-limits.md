---
title: Die Ratenlimits der REST-API einhalten
description: Die REST-API begrenzt die Anfragen eines Arbeitsbereichs und jedes Tokens pro Minute. Über einem Limit antwortet sie mit 429 und einem Retry-After-Header.
order: 3
updated: "2026-12-04"
related: [docs/rest-api/errors, docs/rest-api/pagination, docs/rest-api/authentication]
source: 98e80d547fe7
---

Jeder Arbeitsbereich kann {{ fact:api.workspace_limit }} REST-API-Anfragen pro Minute stellen, jedes Token {{ fact:api.read_limit }} Lese- und {{ fact:api.write_limit }} Schreibzugriffe, mit höheren Limits bei größeren Tarifen von Relaticle Cloud. Über einem Limit antwortet die API mit `429` und einem `Retry-After`-Header, der die Wartezeit in Sekunden nennt.

## Limits pro Minute

{{ fact:api.limits }}

Jede Anfrage zählt gegen zwei von drei Zählern: den Zähler des Arbeitsbereichs und einen der Zähler ihres Tokens. Der Zähler des Arbeitsbereichs addiert alle Token im Arbeitsbereich. Jedes Token hat einen Lesezähler für `GET`-Anfragen und die Filter-Endpunkte `POST /v1/{resource}/query` und einen Schreibzähler für jedes andere `POST` und jedes `PUT`, `PATCH` und `DELETE`. Jede Anfrage, die die Prüfung von Token und Arbeitsbereich besteht, zählt, auch eine, die an der Validierung scheitert. Ein Token, dessen Schreibzugriffe aufgebraucht sind, kann weiter lesen, solange der Arbeitsbereich noch Anfragen übrig hat.

## Die Header lesen

Jede Antwort auf eine Anfrage, die diese Prüfungen besteht, trägt einen Zähler:

```
x-ratelimit-limit: 300
x-ratelimit-remaining: 299
```

Die Header zeigen den Zähler mit den wenigsten verbleibenden Anfragen. Meist ist das der Lese- oder Schreibzähler des Tokens, und der Zähler des Arbeitsbereichs, sobald andere Token ihn größtenteils aufgebraucht haben.

## Auf 429 reagieren

Eine Anfrage über einem Limit liefert:

```
HTTP/2 429
retry-after: 23
x-ratelimit-limit: 60
x-ratelimit-remaining: 0
x-ratelimit-reset: 1796382857

{"message": "Too Many Attempts."}
```

::::steps
1. Lesen Sie `Retry-After`, die Sekunden bis zum Zurücksetzen des Zählers. `X-RateLimit-Reset` nennt denselben Zeitpunkt als Unix-Zeitstempel.
2. Warten Sie so lange und senden Sie die Anfrage dann erneut. Es wurde nichts geschrieben, daher läuft ein wiederholter Schreibzugriff nie doppelt.
3. Verteilen Sie einen Massenauftrag über die Zeit, statt sofort zu wiederholen. Wenn `X-RateLimit-Remaining` sich `0` nähert, werden Sie langsamer.
::::

Eine Filterabfrage zählt als Lesezugriff. Um viele Einträge mit weniger Anfragen abzurufen, fordern Sie bis zu {{ fact:api.max_page_size }} pro Seite an, wie [Durch eine Liste blättern](/de/developers/rest-api/pagination) erklärt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Zeitfenster | Eine Minute, gezählt pro Arbeitsbereich und pro Token |
| Ein Limit erhöhen | In Relaticle Cloud erhöht ein Tarif mit höherem Durchsatz alle drei Zähler um denselben Faktor |
| Selbst gehostete Installationen | Die Tabelle zeigt die Limits der Installation, für jeden Arbeitsbereich gleich |
| Gescheiterte Prüfungen | Eine Anfrage ohne gültiges Token (`401`) oder außerhalb des Arbeitsbereichs des Tokens (`403`) zählt nicht |
| MCP-Server | Hat ein eigenes Limit von {{ fact:mcp.limits }} Tool-Anfragen pro Minute und Benutzer, höher bei größeren Tarifen und getrennt von diesen |
| KI-Credits | Die REST-API verbraucht nie welche |
