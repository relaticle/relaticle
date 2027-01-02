---
title: Facturation et offres
description: Relaticle Cloud facture l'offre de chaque espace de travail, pas le nombre de membres. Le propriétaire s'abonne dans Facturation, pendant ou après l'essai.
order: 3
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/ai-credits-and-limits, help/workspace/rename-or-delete-your-workspace]
source: eaf4f468bce3
---

Relaticle Cloud facture chaque espace de travail au prix de son offre, quel que soit le nombre de ses membres. Votre premier espace de travail commence par un essai de Cloud Pro de {{ fact:trial.days }} jours, sans carte bancaire.

:::who
{{ fact:roles.can.billing.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Facturation**.
2. Sous **Choisissez votre offre**, sélectionnez **Annuel** ou **Mensuel**.
3. Cliquez sur **S'abonner maintenant** dans Cloud Pro ou Cloud Scale, puis terminez le paiement sur la page de Stripe.
::::

Les autres membres ne voient **Facturation** ni dans le menu ni dans les **Paramètres de l'espace de travail**. Un lien vers cette page, comme celui qui s'affiche quand les crédits IA sont épuisés, leur montre l'offre et les crédits et indique le propriétaire qui gère la facturation.

## Ce que coûte chaque offre

{{ fact:plans.table }}

Chaque offre inclut des membres et des enregistrements en nombre illimité. Pour Enterprise, nous fixons les conditions ensemble : cliquez sur **Contactez-nous** sur la page Facturation.

## L'essai

L'essai fonctionne avec Cloud Pro, {{ fact:trial.credits }} crédits d'IA et jusqu'à {{ fact:trial.mailboxes }} boîte mail connectée. Les crédits de l'essai ne sont pas rechargés. Les [séquences](/fr/help/sequences), les modèles d'IA premium, les crédits mensuels de l'offre et les packs de crédits se débloquent avec votre premier paiement d'abonnement. Si vous vous abonnez pendant l'essai, votre carte n'est débitée qu'à la fin de l'essai. Les limites de l'essai s'appliquent jusque-là.

Chaque propriétaire a droit à un essai et à un budget de {{ fact:trial.credits }} crédits d'IA, partagé par tous ses espaces de travail. Ce budget couvre un essai et tout abonnement pas encore débité. Un espace de travail que vous créez ensuite n'a son propre essai que si vous payez pour un autre espace de travail. Sinon, il affiche d'abord le choix de l'offre, car Relaticle Cloud n'a pas d'offre gratuite.

Quand un essai se termine sans abonnement, l'espace de travail est mis en pause. Le propriétaire peut cliquer une fois sur **Demander une prolongation de l'essai**, sur la page de l'espace en pause, pour obtenir {{ fact:trial.extension_days }} jours de plus. Les crédits d'IA ne sont pas rechargés pendant la prolongation.

Nous conservons un espace de travail en pause après l'essai pendant {{ fact:trial.keep_days }} jours après la dernière connexion. Si personne ne se connecte ni ne choisit d'offre pendant ce temps, nous le supprimons avec ses enregistrements. Nous écrivons d'abord deux fois au propriétaire par e-mail. Si personne ne s'est connecté depuis la fin de l'essai, le délai part de cette date. Un espace de travail qui a acheté des crédits d'IA n'est jamais supprimé de cette façon.

## Changer ou résilier l'offre

**Gérer l'abonnement** sur la page Facturation ouvre le portail de facturation. Vous y mettez à jour le moyen de paiement, téléchargez les factures, changez d'offre ou résiliez. Une offre résiliée reste active jusqu'à la fin de la période payée, et la page Facturation propose jusque-là un bouton au nom de l'offre, par exemple **Conserver Cloud Pro**.

Pour une offre facturée par Relaticle, comme Enterprise, les changements d'offre passent par nous. **Gérer l'abonnement** sert à en payer les factures.

## Quand un abonnement prend fin

L'espace de travail est mis en pause : l'application, la REST API, le MCP server et Rela, l'assistant IA intégré, s'arrêtent, et la synchronisation des e-mails et de l'agenda se met aussi en pause. Vos enregistrements restent stockés. Le propriétaire rouvre l'espace de travail avec tous ses enregistrements en cliquant sur **Choisir une offre** sur la page de l'espace en pause, puis en s'abonnant.

## Crédits d'IA

Les crédits de l'offre sont rechargés chaque mois, au jour où l'abonnement a commencé, y compris sur les offres annuelles. **Acheter plus de crédits** sur la page Facturation ajoute un pack de crédits ponctuel. Les crédits achetés sont utilisés après les crédits mensuels et sont conservés à chaque recharge. Le coût d'un message ou d'un texte IA dans une séquence est expliqué dans [Consulter vos crédits et limites IA](/fr/help/ai-assistant/ai-credits-and-limits).

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Qui paie | Seul le propriétaire de l'espace de travail s'abonne, prolonge un essai, achète des crédits ou ouvre le portail de facturation |
| Essai | {{ fact:trial.days }} jours, un par propriétaire, ou sur un autre espace de travail tant que vous payez pour un espace différent, plus une prolongation de {{ fact:trial.extension_days }} jours à sa fin |
| Offre gratuite | Aucune. Les installations auto-hébergées sont gratuites, comme l'explique [Auto-hébergement](/fr/developers/self-hosting) |
| Espace de travail en pause après l'essai | Supprimé après {{ fact:trial.keep_days }} jours sans connexion, sauf s'il a acheté des crédits d'IA |
| Supprimer un espace de travail | Résilie son abonnement à la fin de la période payée. Annuler la suppression ne le réactive pas : choisissez le bouton pour conserver l'offre tant que la période payée n'est pas terminée, ou abonnez-vous de nouveau ensuite |
| Offre facturée par Relaticle | L'espace de travail ne peut pas être supprimé tant que nous n'avons pas mis fin à l'offre |
