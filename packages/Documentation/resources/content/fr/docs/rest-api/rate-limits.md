---
title: Respecter les limites de l'API REST
description: L'API REST limite les requêtes par minute d'un espace de travail et de chaque jeton. Au-delà d'une limite, elle répond 429 avec un en-tête Retry-After.
order: 3
updated: "2026-12-04"
related: [docs/rest-api/errors, docs/rest-api/pagination, docs/rest-api/authentication]
source: 98e80d547fe7
---

Chaque espace de travail peut envoyer {{ fact:api.workspace_limit }} requêtes à l'API REST par minute, et chaque jeton {{ fact:api.read_limit }} lectures et {{ fact:api.write_limit }} écritures, avec des limites plus hautes sur les offres supérieures de Relaticle Cloud. Au-delà d'une limite, l'API répond `429` avec un en-tête `Retry-After` qui donne les secondes à attendre.

## Limites par minute

{{ fact:api.limits }}

Chaque requête compte dans deux des trois compteurs : celui de l'espace de travail et l'un des compteurs de son jeton. Le compteur de l'espace de travail additionne tous les jetons de l'espace de travail. Chaque jeton a un compteur de lectures pour les requêtes `GET` et les endpoints de filtre `POST /v1/{resource}/query`, et un compteur d'écritures pour tout autre `POST` et chaque `PUT`, `PATCH` et `DELETE`. Toute requête qui passe les contrôles du jeton et de l'espace de travail compte, même si elle échoue à la validation. Un jeton qui a épuisé ses écritures peut encore lire tant qu'il reste des requêtes à l'espace de travail.

## Lire les en-têtes

Chaque réponse à une requête qui passe ces contrôles porte un compteur :

```
x-ratelimit-limit: 300
x-ratelimit-remaining: 299
```

Les en-têtes montrent le compteur auquel il reste le moins de requêtes. C'est en général le compteur de lectures ou d'écritures du jeton, et celui de l'espace de travail quand d'autres jetons en ont utilisé la plus grande part.

## Gérer un 429

Une requête au-delà d'une limite renvoie :

```
HTTP/2 429
retry-after: 23
x-ratelimit-limit: 60
x-ratelimit-remaining: 0
x-ratelimit-reset: 1796382857

{"message": "Too Many Attempts."}
```

::::steps
1. Lisez `Retry-After`, les secondes avant la remise à zéro du compteur. `X-RateLimit-Reset` donne le même moment sous forme d'horodatage Unix.
2. Attendez ce délai, puis renvoyez la requête. Rien n'a été écrit, donc une écriture renvoyée ne s'exécute jamais deux fois.
3. Étalez un traitement en masse dans le temps au lieu de réessayer aussitôt. Quand `X-RateLimit-Remaining` approche de `0`, ralentissez.
::::

Une requête de filtre compte comme une lecture. Pour obtenir beaucoup d'enregistrements en moins de requêtes, demandez jusqu'à {{ fact:api.max_page_size }} par page, comme l'explique [Parcourir une liste page par page](/fr/developers/rest-api/pagination).

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Fenêtre | Une minute, comptée par espace de travail et par jeton |
| Relever une limite | Sur Relaticle Cloud, une offre au débit plus élevé relève les trois compteurs du même facteur |
| Installations auto-hébergées | Le tableau montre les limites de l'installation, les mêmes pour chaque espace de travail |
| Contrôles échoués | Une requête sans jeton valide (`401`) ou hors de l'espace de travail du jeton (`403`) ne compte pas |
| MCP server | A sa propre limite de {{ fact:mcp.limits }} requêtes d'outils par minute et par utilisateur, plus haute sur les offres supérieures et séparée de celles-ci |
| Crédits IA | L'API REST n'en dépense jamais |
