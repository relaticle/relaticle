---
title: Facturation et offres
description: Relaticle Cloud est facturé par espace de travail, jamais par siège. Essais, abonnements, crédits et mise en pause expliqués.
order: 3
updated: "2026-11-08"
feature: Billing
related: [help/ai-assistant/ai-credits-and-limits, help/workspace/rename-or-delete-your-workspace]
source: 4ead3eac976a
---

Relaticle Cloud est facturé **par espace de travail, jamais par siège** : vous pouvez
donc inviter toute votre équipe sans que le prix bouge. La page **Facturation** se
trouve sous le nom de votre espace de travail dans la barre latérale. Les actions
d'abonnement y appartiennent au propriétaire de l'espace de travail, et les autres
membres voient à qui s'adresser.

## Ce que coûte chaque offre

{{ fact:plans.table }}

Cloud Pro est l'offre d'entrée de gamme : membres et enregistrements illimités,
des modèles IA premium, l'API REST et le MCP server, et un support par e-mail.
Cloud Scale s'adresse aux équipes qui travaillent sur Relaticle toute la
journée. Elle inclut tout Cloud Pro, avec plus de crédits d'IA et de boîtes mail
connectées, un débit plus élevé pour l'API REST et le MCP server, et un support
prioritaire. Enterprise s'adresse aux déploiements plus importants. Passez de
Pro à Scale depuis la page Facturation. Stripe calcule le changement au
prorata. La [page des tarifs](/fr/pricing) donne les détails.

## L'essai

Votre premier espace de travail Cloud démarre **automatiquement un essai Pro de {{ fact:trial.days }}
jours, sans carte bancaire**. Un espace de travail que vous ajoutez plus tard ne
démarre son propre essai que tant que vous êtes abonné sur un autre. Sinon, il s'ouvre
sur le choix de l'offre. L'essai inclut tout Cloud Pro, avec {{ fact:trial.credits }} crédits d'IA. Les boîtes mail connectées sont
limitées à {{ fact:trial.mailboxes }} pendant l'essai. Les modèles IA premium se débloquent dès que l'espace de
travail contient un enregistrement à lui. Abonnez-vous pendant l'essai et l'allocation
complète de l'offre démarre tout de suite.
À la fin de l'essai, abonnez-vous depuis la page Facturation pour garder l'accès à
Cloud. Sans abonnement, l'espace de travail est mis en pause. Si vous avez besoin de
plus de temps, le propriétaire peut prolonger l'essai de {{ fact:trial.extension_days }} jours, une seule fois,
depuis la page Facturation. Les crédits d'IA ne se renouvellent pas pendant la
prolongation. Relaticle Cloud n'a pas d'offre gratuite.

Nous conservons un espace de travail d'essai en pause pendant {{ fact:trial.keep_days }} jours après la
dernière connexion. Si personne ne se connecte ni ne choisit une offre pendant ce
délai, nous le supprimons avec ses enregistrements. Nous écrivons d'abord deux fois au
propriétaire.

## Gérer l'abonnement

**Gérer l'abonnement** ouvre le portail de facturation, où vous mettez à jour le
moyen de paiement, téléchargez les factures et passez de la facturation mensuelle à
annuelle. Une résiliation conserve votre offre jusqu'à la fin de la période payée.
Avec Enterprise, le portail sert à payer les factures et à mettre à jour le moyen de
paiement. Les changements d'offre passent par nous.

## Si l'abonnement prend fin

L'espace de travail est **mis en pause**. L'application, l'API, le MCP server et Rela
ne sont plus accessibles, mais **vos enregistrements sont en sécurité** et restent stockés.
Se réabonner rétablit tout exactement comme avant. Le propriétaire peut toujours
supprimer un espace de travail en pause, et son délai de grâce de suppression de {{ fact:deletion.grace_days }}
jours s'applique comme d'habitude.

## Crédits d'IA

L'allocation mensuelle de crédits de l'offre se renouvelle à chaque période de
facturation. Les espaces de travail payants peuvent acheter des **packs de crédits**
ponctuels depuis la page Facturation. Les crédits achetés ne sont dépensés qu'après
l'allocation mensuelle et n'expirent jamais. La même page indique combien de crédits
l'espace de travail a utilisés sur la période. Ce que sont les crédits et ce que
coûtent les messages est expliqué dans
[Crédits d'IA et limites de débit](/fr/help/ai-assistant/ai-credits-and-limits).

## Plutôt l'auto-hébergement

Relaticle est open source (AGPL-3.0). Les installations auto-hébergées sont gratuites
pour toujours, sans abonnement et sans mise en pause des espaces de travail, et l'IA
fonctionne avec vos propres clés de fournisseur. L'assistant n'y comptabilise pas les
crédits. Seule s'applique une limite d'envoi par minute, que
l'opérateur peut modifier. Consultez le [Guide d'auto-hébergement](/fr/developers/self-hosting).
