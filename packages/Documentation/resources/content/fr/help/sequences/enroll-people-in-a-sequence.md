---
title: Inscrire des personnes à une séquence
description: Démarrez une séquence publiée pour un enregistrement ou toute une liste. Vous voyez le plan de chacun avec les vraies dates avant le début.
order: 2
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/create-a-sequence]
source: 301a252a7a47
---

Ouvrez la séquence, cliquez sur **Inscrire**, cherchez un enregistrement et vérifiez son plan. Quand les dates sont bonnes, cliquez de nouveau sur **Inscrire**, et la première attente commence.

:::who
{{ fact:roles.can.records.create }}
:::

## En démarrer un ou plusieurs

Vous pouvez partir de quatre endroits :

- Dans la séquence, cliquez sur **Inscrire** et cherchez des enregistrements.
- Dans une liste comme **Personnes**, cochez les lignes et cliquez sur **Inscrire à une séquence**.
- Sur la page d'un enregistrement, cliquez sur l'icône **Inscrire à une séquence**.
- Demandez à Rela, l'assistant IA intégré, par exemple "inscris Maya Brooks à la relance après démo".

Un enregistrement peut être une personne, une entreprise ou une opportunité. Pour une entreprise ou une opportunité, vous choisissez qui reçoit les e-mails.

## Vérifier le plan

La fenêtre liste les enregistrements d'un côté et le plan de l'enregistrement choisi de l'autre. Vous pouvez changer le texte ou une attente pour cet enregistrement seul. Une étape qui se fait sans personne ne peut pas y être changée.

| Marque | Sens |
|---|---|
| **Prête** | Commence quand vous cliquez sur **Inscrire** |
| **À vérifier** | Il vous reste un choix à faire, comme la personne ou l'adresse e-mail |
| **Ignorée** | Ne peut pas commencer maintenant. Le motif est affiché |

Si une personne n'a qu'une adresse e-mail, elle est choisie pour vous. Si elle en a plusieurs, vous en choisissez une.

Si la personne a déjà des relances ouvertes dans une autre séquence, le nouveau parcours attend que son responsable clique sur **Démarrer quand même**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Enregistrements à la fois | Jusqu'à {{ fact:sequences.max_records }} |
| Même enregistrement deux fois | Un seul parcours ouvert par séquence. Une fois terminé, **Recommencer** en démarre un nouveau |
| Inscriptions en cours | Gardent la version avec laquelle elles ont commencé. Publier ne change que les nouvelles |
| **Nouvelles inscriptions** désactivées | Empêche de nouveaux enregistrements de commencer. Celles en cours continuent |
| Rela | Un parcours qui envoie des e-mails seul a son propre bouton d'approbation, à part du reste du plan |
