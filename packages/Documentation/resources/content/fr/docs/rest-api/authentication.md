---
title: Authentifier les requêtes à l'API REST
description: Envoyez un jeton d'accès personnel comme jeton Bearer à chaque requête à l'API REST. Le jeton atteint un espace de travail, avec les autorisations cochées.
order: 2
updated: "2026-12-06"
related: [docs/rest-api/overview, docs/rest-api/errors, docs/mcp/any-mcp-client]
source: 4a64ad316940
---

Envoyez un jeton d'accès personnel à chaque requête à l'API REST sous la forme `Authorization: Bearer YOUR_TOKEN`. Le jeton atteint le seul espace de travail que vous avez choisi en le créant, et seulement les endpoints que ses autorisations permettent.

:::who
Chaque membre d'un espace de travail peut créer un jeton pour celui-ci, et le jeton agit avec le rôle de ce membre. Le formulaire ne propose **Créer**, **Mettre à jour** et **Supprimer** qu'à un rôle qui peut modifier les enregistrements. {{ fact:roles.can.records.create }}
:::

## Créer un jeton

Le même jeton sert pour l'API REST et le [serveur MCP](/fr/developers/mcp).

::::steps
1. Dans Relaticle, ouvrez le menu de votre avatar et sélectionnez **Jetons d'accès**.
2. Sous **Créer un jeton d'accès**, saisissez un **Nom du jeton** et choisissez l'**Espace de travail**.
3. Choisissez une **Expiration**. La valeur par défaut est **180 jours**, et **Sans expiration** est aussi proposé.
4. Sous **Autorisations**, gardez **Lire** coché et cochez **Créer**, **Mettre à jour** ou **Supprimer** selon les écritures de votre intégration. Cochez **Lire les e-mails**, **Rédiger des brouillons d'e-mail** ou **Envoyer des e-mails** uniquement pour un agent MCP qui gère les e-mails.
5. Cliquez sur **Créer**, puis copiez le jeton depuis la fenêtre **Jeton d'accès**. Relaticle ne l'affiche qu'une fois.
::::

## Tester l'authentification

Vérifiez le jeton avec `GET /v1/user`, qui renvoie le membre au nom duquel il agit :

```bash
curl https://api.relaticle.com/v1/user \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

Un jeton valide renvoie `200` avec votre nom et votre e-mail. Un jeton absent, erroné, expiré ou supprimé renvoie `401` avec `{"message":"Unauthenticated."}`. Gardez le jeton dans une variable d'environnement ou un coffre à secrets, jamais dans du code que vous partagez.

## Autorisations d'un jeton d'accès

Chaque endpoint demande une autorisation, qui suit le plus souvent la méthode HTTP. Un jeton qui ne l'a pas reçoit `403` avec `{"message":"Invalid ability provided."}`.

| Autorisation | Permet |
|---|---|
| **Lire** | Les requêtes `GET` et les endpoints de filtre `POST /v1/{resource}/query` |
| **Créer** | Les requêtes `POST` qui créent un enregistrement |
| **Mettre à jour** | Les requêtes `PUT` et `PATCH` |
| **Supprimer** | Les requêtes `DELETE` |

Un upsert, `POST /v1/people/upsert` ou `POST /v1/companies/upsert`, demande **Créer** et **Mettre à jour**. Les trois autorisations d'e-mail, **Lire les e-mails**, **Rédiger des brouillons d'e-mail** et **Envoyer des e-mails**, ne s'appliquent qu'au [MCP server](/fr/developers/mcp), car l'API REST n'a pas d'endpoint d'e-mail.

## Gérer vos jetons

**Gérer les jetons d'accès**, sous le formulaire, liste chaque jeton avec son espace de travail, ses autorisations, son expiration et sa dernière utilisation. Chaque ligne a deux boutons :

- Le bouton cadenas, **Modifier les autorisations**, ouvre les autorisations du jeton. Cochez ou décochez-les, puis cliquez sur **Soumettre**. Le changement s'applique à la requête suivante.
- Le bouton de suppression, puis **Supprimer** dans la confirmation, révoquent le jeton aussitôt.

L'espace de travail et l'expiration d'un jeton ne se modifient pas. Créez plutôt un nouveau jeton et supprimez l'ancien.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par jeton. Un membre de plusieurs espaces de travail crée un jeton pour chacun |
| Expiration | De 1 jour à 1 an, ou sans expiration. La valeur par défaut est 180 jours |
| Affiché une fois | Relaticle ne stocke qu'une empreinte. Un jeton perdu se remplace, il ne se récupère pas |
| Rôle | Le jeton ne fait jamais plus que ce que votre rôle permet. Un changement de rôle s'applique aux jetons existants |
| Quitter un espace de travail | Ses jetons cessent de fonctionner avec `403` |
