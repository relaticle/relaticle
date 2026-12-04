---
title: Choisir le modèle d'IA utilisé par Rela
description: Choisissez le modèle de Rela depuis la zone de message, ou laissez Auto. Sur Relaticle Cloud, le multiplicateur de crédits module le coût d'un message.
order: 3
updated: "2026-12-04"
related: [help/ai-assistant/ai-credits-and-limits, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/research-a-company-with-rela]
source: cbfaf92bf3cd
---

Cliquez sur **Sélectionner le modèle d'IA** dans la zone de message et choisissez un modèle, ou laissez **Auto**, qui prend le premier modèle autorisé et passe au suivant si un fournisseur tombe en panne. Sur Relaticle Cloud, le multiplicateur de chaque modèle module le coût d'un message, et les modèles **Pro** demandent l'offre Pro ou supérieure.

::::steps
1. Ouvrez le chat avec Rela, l'assistant IA intégré, sur **Accueil** ou avec **Demander à Rela**.
2. Cliquez sur **Sélectionner le modèle d'IA** à côté du bouton d'envoi. Il affiche le choix actuel, **Auto** par défaut.
3. Choisissez un modèle dans la liste. Une coche indique celui qui est utilisé.
::::

![Le sélecteur de modèle ouvert au-dessus de la zone de message, listant Auto, Sonnet 5.5, Sonnet 5, GPT 5.5 et Opus 5.5, puis trois modèles auto-hébergés](/help-assets/ai-assistant/choose-an-ai-model-1.png)

## Modèles et leur coût

{{ fact:chat.models }}

Le multiplicateur module le coût d'un message en crédits, comme l'explique [Consulter vos crédits et limites IA](/fr/help/ai-assistant/ai-credits-and-limits). Auto coûte ce que coûte le modèle qu'il a choisi. Sur Relaticle Cloud, **Offre minimale** indique la première offre qui inclut chaque modèle.

Un modèle que votre offre n'inclut pas porte un badge **Pro**, et un clic dessus affiche **Disponible avec l'offre Pro.** avec un lien **Mettre à niveau**. Pendant l'essai, le badge affiche **Verrouillé** jusqu'à ce que l'espace de travail contienne un enregistrement à lui.

## Limites et ce qu'il ne peut pas faire

| Limite | Détail |
|---|---|
| À qui s'applique le choix | À vous seul. Chaque membre choisit le sien, et le chat complet retient votre choix dans le navigateur où vous l'avez fait |
| Modèles auto-hébergés | Une installation peut ajouter Ollama ou tout endpoint compatible OpenAI. Ses modèles apparaissent à la fin de la même liste |
| Recherche web | Seuls les modèles Claude et GPT peuvent chercher sur le web. Voir [Rechercher une entreprise avec Rela](/fr/help/ai-assistant/research-a-company-with-rela) |
| Un fournisseur en panne | Auto passe au modèle suivant. Un modèle que vous avez choisi vous-même affiche l'erreur à la place |
