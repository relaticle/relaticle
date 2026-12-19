---
title: Parcourir une liste de l'API REST page par page
description: L'API REST renvoie 15 enregistrements par page par défaut, jusqu'à 100 avec per_page. Paginez par numéro avec page, ou par curseur pour les longs résultats.
order: 5
updated: "2026-12-04"
related: [docs/rest-api/overview, docs/rest-api/rate-limits, docs/rest-api/errors]
source: cc39464c95c3
---

Une liste d'entreprises, de personnes, d'opportunités, de tâches ou de notes de l'API REST renvoie {{ fact:api.page_size }} enregistrements par page, sauf si `per_page` fixe de 1 à {{ fact:api.max_page_size }}. Demandez la page suivante par numéro avec `page`, ou envoyez `cursor=true` et suivez `meta.next_cursor` dans un long résultat.

## Paginer par numéro

```bash
curl "https://api.relaticle.com/v1/companies?per_page=50&page=2" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

La réponse porte la position sous `meta` et des URL prêtes à l'emploi sous `links` :

| Clé | Contient |
|---|---|
| `meta.current_page`, `meta.last_page` | Cette page et la dernière |
| `meta.total` | Le nombre d'enregistrements qui correspondent |
| `meta.per_page`, `meta.from`, `meta.to` | La taille de page et les positions du premier et du dernier enregistrement de cette page |
| `links.next`, `links.prev` | L'URL de la page suivante ou précédente, ou `null` |

Arrêtez-vous quand `links.next` vaut `null`. Une `page` au-delà de la dernière renvoie `200` avec une liste `data` vide.

## Paginer avec un curseur

Un curseur retient votre position dans la liste, donc un enregistrement ajouté pendant la pagination ne décale jamais la page suivante. Utilisez-le pour lire tout un espace de travail, par exemple pour une synchronisation.

::::steps
1. Envoyez `cursor=true` pour la première page : `GET /v1/companies?per_page=100&cursor=true`.
2. Lisez `meta.next_cursor` dans la réponse.
3. Envoyez la même requête avec `cursor` égal à cette valeur. `links.next` contient la même URL.
4. Arrêtez-vous quand `meta.next_cursor` vaut `null`.
::::

Une réponse avec curseur n'a ni `total`, ni `current_page`, ni `last_page`. Elle trie par `name` (`title` pour les tâches et les notes), `created_at` ou `updated_at`, et par défaut par `created_at` décroissant.

## Paginer une requête de filtre

Un corps de `POST /v1/{resource}/query` accepte `per_page`, `page` et `cursor` comme la chaîne de requête. Pour obtenir la page suivante, renvoyez le même corps avec la `page` suivante, ou avec `cursor` égal à `meta.next_cursor`. Les URL de `links` d'une requête de filtre ne se récupèrent pas avec `GET`, donc paginez en renvoyant le corps.

```json
{"filter": {"name": {"$contains": "North"}}, "per_page": 100, "cursor": true}
```

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Taille de page | `per_page` de 1 à {{ fact:api.max_page_size }}. Un nombre hors de cette plage renvoie `422` |
| `page` et `cursor` ensemble | `422`. Envoyez l'un ou l'autre |
| Un curseur illisible | `422`. Envoyez `true`, ou un `next_cursor` de la page précédente |
| Un curseur avec un tri par attribut personnalisé | `400`. Triez par attribut personnalisé avec `page` uniquement |
| Un curseur d'un autre tri | Peut renvoyer `422`. Gardez le même `sort` pour chaque page |
| Numéro de page | Jusqu'à {{ fact:api.max_page }}. Une `page` plus haute renvoie `422` |
| Liste des attributs personnalisés | `GET /v1/custom-attributes` accepte `page` et `per_page`, mais pas de curseur |
| Requêtes | Chaque page compte comme une lecture dans les [limites de requêtes](/fr/developers/rest-api/rate-limits) |
