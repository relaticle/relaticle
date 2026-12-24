---
title: Gérer les erreurs de l'API REST
description: Chaque erreur de l'API REST renvoie du JSON avec un message, et un 422 ajoute un objet errors par champ. Ce que signifie chaque code et comment le corriger.
order: 4
updated: "2026-12-24"
related: [docs/rest-api/rate-limits, docs/rest-api/authentication, docs/rest-api/overview]
source: 85f24c35e666
---

Chaque erreur de l'API REST renvoie un corps JSON avec un `message` qui dit ce qui s'est mal passé. Un échec de validation renvoie `422` et ajoute un objet `errors` dont les clés nomment le champ ou le chemin du filtre à corriger.

## Gérer une erreur

::::steps
1. Décidez selon le statut HTTP. Le tableau des [codes de statut](#codes-de-statut) indique ce que chacun signifie et ce qu'il faut faire.
2. Sur un `422`, lisez chaque clé sous `errors`, corrigez le champ ou le chemin de filtre qu'elle nomme, puis renvoyez la requête.
3. Sur un `429`, attendez le nombre de secondes indiqué par l'en-tête `Retry-After`, puis renvoyez la même requête.
::::

## Le corps de l'erreur

La plupart des erreurs ne portent qu'un message, comme ce `403` d'un jeton sans l'autorisation :

```json
{"message": "Invalid ability provided."}
```

Un `422` ajoute `errors`. Chaque clé nomme un champ, ou le chemin dans un filtre, et liste ses messages :

```json
{
  "message": "The per page field must not be greater than 100.",
  "errors": {
    "per_page": ["The per page field must not be greater than 100."]
  }
}
```

Lisez `errors` pour corriger une requête, et montrez `message` à une personne. La [référence de l'API](/developers/api) liste les erreurs que chaque endpoint peut renvoyer.

## Codes de statut

| Statut | Signification | Que faire |
|---|---|---|
| `400` | Un nom de `sort`, d'`include` ou de `fields` que l'endpoint n'accepte pas. Le message liste les noms autorisés | Utilisez un nom du message |
| `401` | Aucun jeton, ou un jeton erroné, expiré ou supprimé : `Unauthenticated.` | Envoyez un jeton valide. Voir [Authentifier les requêtes à l'API REST](/fr/developers/rest-api/authentication) |
| `402` | Relaticle Cloud uniquement : l'espace de travail est en pause, ou un endpoint de séquences a été appelé sans offre payante. Le corps ajoute un code sous `error` et une `upgrade_url` | Abonnez l'espace de travail, puis réessayez |
| `403` | Le jeton n'a pas l'autorisation de la méthode, son membre a quitté l'espace de travail, ou le rôle ne peut pas faire cette modification | Créez un jeton avec l'autorisation, ou interrogez un administrateur sur votre rôle |
| `404` | Aucun enregistrement avec cet ID dans l'espace de travail du jeton, ou aucun endpoint de ce nom | Vérifiez l'ID et le chemin |
| `409` | Un upsert a trouvé plus d'un enregistrement. Le corps liste jusqu'à {{ fact:api.upsert_match_limit }} ID sous `matches`, et rien n'a été écrit | Fusionnez les doublons, puis réessayez |
| `413` | Un corps de requête de filtre de plus de {{ fact:api.query_body_limit }} | Répartissez le filtre sur plusieurs requêtes |
| `422` | La requête a échoué à la validation. `errors` nomme chaque champ à corriger | Corrigez les champs nommés |
| `429` | Une limite de requêtes a été atteinte | Attendez les secondes de `Retry-After`. Voir [Respecter les limites de l'API REST](/fr/developers/rest-api/rate-limits) |

## Erreurs de filtre

Une erreur de filtre est un `422` dont la clé est le chemin de la partie à corriger. Un nom de filtre inconnu en fait partie. Cet exemple vient d'une liste d'entreprises, et le message liste les noms que vous pouvez utiliser :

```json
{
  "message": "Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not.",
  "errors": {
    "filter.stage": ["Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not."]
  }
}
```

Ces requêtes renvoient aussi `422` :

- Un opérande de date qui n'est ni `YYYY-MM-DD` ni une date-heure ISO 8601.
- Un opérande vide, comme `{"$contains": "   "}`. Utilisez `$is_empty` pour trouver les enregistrements sans valeur.
- Un corps de requête de filtre qui n'est pas un objet JSON. Cela comprend du JSON tronqué, une chaîne ou un nombre seuls, et un corps envoyé sans le type de contenu `application/json`. Un corps vide et une liste vide `[]` comptent comme une absence de filtre.
- Une clé du corps que l'endpoint n'accepte pas. Le message liste les clés acceptées.
- Un filtre plat de l'ancienne API, comme `filter[company_id]` ou `filter[assignee_ids]`. Le message nomme le remplacement, par exemple `company_id was replaced. Use company (or companies) with $in.`

Un `sort` sur un attribut personnalisé qui contient une liste, comme un e-mail, un téléphone, un lien ou des tags, renvoie `400`, comme tout autre tri que l'endpoint n'accepte pas.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Langue | Les messages traduits utilisent la langue par défaut de l'installation, pas celle du membre. Certains messages sont toujours en anglais. Relaticle Cloud répond en anglais |
| Codes d'erreur | Aucun code lisible par une machine pour chaque erreur, sauf `workspace_subscription_required` sur un `402`. Décidez selon le statut et les clés de `errors` |
