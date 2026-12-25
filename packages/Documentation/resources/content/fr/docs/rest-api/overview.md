---
title: Lire et écrire des enregistrements par API REST
description: L'API REST de Relaticle lit et écrit les entreprises, personnes, opportunités, tâches et notes d'un espace de travail, avec un jeton d'accès personnel.
order: 1
updated: "2026-12-25"
related: [docs/rest-api/authentication, docs/rest-api/pagination, docs/mcp/overview]
source: 27f72f65b695
---

L'API REST de Relaticle, à `https://api.relaticle.com/v1`, lit, crée, met à jour et supprime les entreprises, personnes, opportunités, tâches et notes d'un espace de travail. Authentifiez vos requêtes avec un jeton d'accès personnel.

La [référence de l'API](/developers/api) liste chaque endpoint, chaque paramètre et chaque réponse, et la spécification OpenAPI se trouve à l'adresse [/openapi.json](/openapi.json). Utilisez l'API pour synchroniser des enregistrements avec un autre système ou pour créer votre propre intégration. Un agent IA se connecte plutôt via le [MCP server](/fr/developers/mcp).

## Faire votre première requête

::::steps
1. Créez un jeton d'accès personnel avec l'autorisation **Lire**, comme le décrit [Authentifier les requêtes à l'API REST](/fr/developers/rest-api/authentication).
2. Listez les entreprises de l'espace de travail du jeton :

   ```bash
   curl https://api.relaticle.com/v1/companies \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Accept: application/json"
   ```

3. Lisez la réponse. C'est du JSON au format [JSON:API](https://jsonapi.org/). `data` contient les {{ fact:api.page_size }} premières entreprises, de la plus récente à la plus ancienne, chacune avec les valeurs de ses attributs personnalisés sous `custom_attributes`. `meta` et `links` mènent à la page suivante, comme l'explique [Parcourir une liste page par page](/fr/developers/rest-api/pagination).
::::

## URL de base

Relaticle Cloud sert l'API à l'adresse `https://api.relaticle.com/v1`. Une installation auto-hébergée la sert à `{APP_URL}/api/v1`, ou sur son propre domaine quand `API_DOMAIN` est défini.

## Ressources

| Ressource | Chemin |
|---|---|
| Entreprises | `/v1/companies` |
| Personnes | `/v1/people` |
| Opportunités | `/v1/opportunities` |
| Tâches | `/v1/tasks` |
| Notes | `/v1/notes` |
| Attributs personnalisés | `/v1/custom-attributes` (lecture seule) |
| Séquences | `/v1/sequences` pour lire, enregistrer, publier, copier et archiver des séquences de suivi, `/v1/sequences/runs` pour les enregistrements qui y sont inscrits, et `/v1/sequences/{id}/report` pour les totaux et les taux d'une séquence. Sur Relaticle Cloud, les séquences demandent une offre payante. Voir la [référence de l'API](/developers/api) |
| Authentification | `/v1/user`, le membre au nom duquel agit un jeton. Voir [Authentifier les requêtes à l'API REST](/fr/developers/rest-api/authentication) |

Chaque ressource d'enregistrement permet de lister (`GET /v1/companies`), créer (`POST`), lire (`GET /v1/companies/{id}`), mettre à jour (`PUT` ou `PATCH`) et supprimer (`DELETE`). Une création renvoie `201` avec le nouvel enregistrement, et une suppression renvoie `204` sans corps. Écrivez un attribut personnalisé par son code dans `custom_attributes`, tel que `GET /v1/custom-attributes` les liste :

```bash
curl https://api.relaticle.com/v1/companies \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "Northwind Logistics", "custom_attributes": {"domains": ["northwind.io"], "icp": true}}'
```

Un attribut de lien vers un enregistrement accepte une liste d'ID d'enregistrements, et la liste remplace tous les liens de l'attribut. Envoyez la liste complète. `[]` ou `null` retire tous les liens. Certains liens ne permettent à un enregistrement d'appartenir qu'à un seul autre enregistrement. Nommer un enregistrement déjà tenu par un autre renvoie `422` avec le nom de cet autre enregistrement. Pour le déplacer, envoyez `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filtrer une liste

Les endpoints de liste des entreprises, personnes, opportunités, tâches et notes acceptent un objet `filter`. Il peut combiner des champs natifs, des attributs personnalisés et des enregistrements liés avec `$and`, `$or` et `$not`. La [référence du MCP server](/fr/developers/mcp/reference#filtrer-les-enregistrements) décrit la grammaire complète, et le MCP server et Rela, l'assistant IA intégré, lisent le même filtre.

`GET /v1/companies?filter[name][$contains]=North` envoie un filtre dans la chaîne de requête, sous forme de crochets imbriqués. La chaîne de requête transmet chaque valeur sous forme de texte, et Relaticle la convertit dans le type du champ.

Un long filtre peut dépasser la limite de longueur de l'URL. Envoyez-le alors dans le corps de la requête. Chacune des cinq ressources d'enregistrement a un endpoint `query` :

```
POST /v1/companies/query
POST /v1/people/query
POST /v1/opportunities/query
POST /v1/tasks/query
POST /v1/notes/query
```

Le corps est un objet JSON. Il accepte `filter`, `sort`, `include`, `fields`, `per_page`, `page` et `cursor`. Chaque clé est facultative, et un objet vide renvoie la première page d'enregistrements. `include` est une chaîne séparée par des virgules ou une liste de noms. Une requête de filtre est une lecture : elle ne demande que l'autorisation **Lire** et compte dans la limite de lectures.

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

La réponse a la même forme que la liste `GET` correspondante, et `include` ajoute les enregistrements liés sous `included`. [Parcourir une liste page par page](/fr/developers/rest-api/pagination) explique comment obtenir la page suivante d'une requête de filtre.

Un opérande de date est `YYYY-MM-DD` ou une date-heure ISO 8601 comme `2026-10-01T09:30:00Z`. Une date-heure avec décalage, comme `2026-10-01T13:00:00+05:00`, est lue comme le même instant en UTC. Une date sans heure couvre toute cette journée UTC.

Un corps vide compte comme une absence de filtre. C'est aussi le cas de `{}` et d'une liste vide `[]`, que PHP envoie pour un tableau vide. Les espaces autour d'un opérande sont ignorés. Utilisez `$is_empty` pour trouver les enregistrements sans valeur.

`sort` accepte un champ natif ou un attribut personnalisé qui contient une seule valeur. Préfixez-le de `-` pour l'ordre décroissant. Les enregistrements sans valeur pour un attribut personnalisé sont triés en dernier dans les deux sens. [Gérer les erreurs de l'API REST](/fr/developers/rest-api/errors) indique ce que renvoie un filtre, un tri ou un corps mal formé.

## Formats de valeur

Relaticle stocke certaines valeurs d'attributs personnalisés sous une seule forme, quelle que soit l'écriture envoyée par une requête. Une lecture renvoie la forme stockée.

| Champ | Stocké sous la forme |
|---|---|
| Téléphone | E.164, comme `+14155550100`. Un poste est conservé sous la forme `;ext=12` |
| Un champ de domaine, comme les `domains` d'une entreprise | L'hôte seul, en minuscules, sans schéma, `www.` ni chemin |
| Autres liens | L'URL, avec l'hôte en minuscules |
| Date et heure | L'instant en UTC. `2026-10-01T13:00:00+05:00` est stocké comme 08:00 UTC |

Un téléphone a besoin d'un indicatif de pays. Un téléphone sans indicatif renvoie `422`.

## Upsert d'une personne ou d'une entreprise

`POST /v1/people/upsert` et `POST /v1/companies/upsert` mettent à jour l'enregistrement qui contient déjà une valeur, ou en créent un quand aucun ne la contient. Indiquez un attribut personnalisé marqué comme unique et la valeur à chercher :

```json
{
  "match": {"field": "emails", "value": "grace.okafor@northwind.io"},
  "name": "Grace Okafor"
}
```

La valeur est comparée sans tenir compte de la casse, y compris dans les champs à plusieurs valeurs. Un domaine correspond avec ou sans schéma et `www.`. L'API renvoie `201` quand elle crée un enregistrement et `200` quand elle en met un à jour. Quand plusieurs enregistrements contiennent la valeur, elle n'écrit rien et renvoie `409` avec jusqu'à {{ fact:api.upsert_match_limit }} des ID correspondants. Un upsert demande les autorisations **Créer** et **Mettre à jour**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par jeton |
| Requêtes | {{ fact:api.workspace_limit }} par minute et par espace de travail, et {{ fact:api.read_limit }} lectures et {{ fact:api.write_limit }} écritures par jeton, davantage sur les offres supérieures. Voir [Respecter les limites de l'API REST](/fr/developers/rest-api/rate-limits) |
| Taille de page | De 1 à {{ fact:api.max_page_size }} enregistrements, {{ fact:api.page_size }} par défaut |
| Corps de requête de filtre | {{ fact:api.query_body_limit }} |
| Attribut de lien vers un enregistrement | {{ fact:links.max_ids }} ID d'enregistrements dans une valeur |
| Attributs personnalisés | Lecture seule. Créez-les et modifiez-les dans l'application |
| E-mails et réunions | Aucun endpoint. Les e-mails passent par le [MCP server](/fr/developers/mcp) pour les agents |
| Relaticle Cloud | Fonctionne pour un espace de travail avec un abonnement ou un essai en cours. Un espace de travail en pause répond `402` |
| Crédits IA | Les requêtes n'en dépensent aucun. Un [texte IA dans une séquence](/fr/help/sequences/create-a-sequence#laisser-lia-écrire-une-partie-de-le-mail) en utilise 1 à l'échéance de son étape, même quand c'est une requête qui a inscrit la personne |
| Installations auto-hébergées | L'API est incluse sans frais |
