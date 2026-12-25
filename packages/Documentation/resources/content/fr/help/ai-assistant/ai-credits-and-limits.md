---
title: Consulter vos crédits et limites IA
description: Chaque message à Rela coûte au moins 1 crédit sur l'allocation mensuelle de Relaticle Cloud. Ce que chaque offre inclut et comment recharger.
order: 4
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/choose-an-ai-model, help/workspace/billing-and-plans]
source: 6644471c594f
---

Sur Relaticle Cloud, chaque message à Rela, l'assistant IA intégré, coûte au moins 1 crédit sur l'allocation mensuelle de l'espace de travail, et davantage avec un modèle cher ou quand il utilise des outils. Le solde se trouve dans les paramètres de l'espace de travail, **Facturation**, **Crédits IA**, et l'allocation se renouvelle chaque mois le jour où l'abonnement a commencé.

:::who
Tous les membres voient le solde. Seul le propriétaire de l'espace de travail peut acheter des crédits.
:::

::::steps
1. Cliquez sur le nom de votre espace de travail dans la barre latérale pour ouvrir ses paramètres, puis ouvrez **Facturation**.
2. Lisez **Crédits IA** : les crédits disponibles, la part de l'allocation mensuelle utilisée et la date de renouvellement.
3. Pour recharger, cliquez sur **Acheter plus de crédits**.
::::

## Ce que chaque offre inclut

{{ fact:credits.table }}

Les crédits appartiennent à tout l'espace de travail, pas à chaque personne. Les espaces de travail payants peuvent acheter des packs de crédits. Les crédits achetés ne sont utilisés qu'après l'allocation mensuelle et n'expirent jamais. Le prix de chaque offre figure dans [Facturation et offres](/fr/help/workspace/billing-and-plans).

## Ce que coûte un message

Une réponse coûte le multiplicateur de crédits du modèle plus un demi-crédit par outil que Rela utilise, comme chercher des enregistrements ou préparer une proposition, arrondi au supérieur. Les multiplicateurs figurent dans [Choisir le modèle d'IA utilisé par Rela](/fr/help/ai-assistant/choose-an-ai-model). Chaque recherche web ajoute {{ fact:chat.web_search_credits }} crédits, comme l'explique [Rechercher une entreprise avec Rela](/fr/help/ai-assistant/research-a-company-with-rela). Le coût final est fixé une fois la réponse terminée.

## Ce que coûte un texte IA dans une séquence

Un e-mail d'une séquence peut contenir des [textes écrits par l'IA](/fr/help/sequences/create-a-sequence#laisser-lia-écrire-une-partie-de-le-mail). Chaque texte utilise 1 crédit par personne, à l'échéance de l'étape. Par exemple, 2 textes dans un e-mail à 50 personnes utilisent 100 crédits. Un texte que l'IA n'a pas pu écrire n'en utilise aucun.

## Quand les crédits sont épuisés

Le chat affiche **Vous avez utilisé tous vos crédits d'IA** avec votre date de renouvellement, et les nouveaux messages attendent jusque-là. Les espaces de travail payants voient un bouton **Ajouter des crédits** dans le même avis. Une étape de séquence avec un texte IA est bloquée, et rien n'est envoyé. Dès qu'il y a de nouveau des crédits, le responsable de l'exécution clique sur **Vérifier de nouveau**. Le reste du CRM continue de fonctionner.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Réponse la moins chère | 1 crédit |
| Renouvellement | Chaque mois le jour où votre abonnement a commencé, offres annuelles comprises. L'allocation d'un essai couvre tout l'essai |
| Messages par minute | Partagés par l'espace de travail, selon l'offre, comme le montre le tableau ci-dessus. Au-delà, le chat affiche **Envoi trop rapide** et envoie votre message tout seul |
| Assistants connectés | Claude, ChatGPT et les autres clients du MCP server ne consomment pas de crédits eux-mêmes. Un texte IA dans une séquence en utilise 1, même quand c'est un assistant qui a inscrit la personne |
| Installations auto-hébergées | Aucune limite de crédits. Rela fonctionne avec votre propre clé de fournisseur ou un modèle local, et seule une limite par minute s'applique, réglée comme le décrit le [guide d'auto-hébergement](/fr/developers/self-hosting) |
