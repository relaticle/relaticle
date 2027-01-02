---
title: Démarrer une séquence avec un déclencheur
description: Proposez un enregistrement à une séquence quand il est créé ou qu'un champ change, puis vérifiez chaque correspondance ou laissez les claires démarrer seules.
order: 5
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/custom-attributes/edit-the-options-in-a-select-field]
source: 7ba3a712979a
---

Ouvrez la séquence et cliquez sur **Ajouter un déclencheur** sur la première carte. Chaque nouvelle correspondance attend ensuite votre vérification avant que quoi que ce soit commence.

:::who
{{ fact:roles.can.members.manage }} Les membres peuvent configurer le déclencheur, et un propriétaire ou un administrateur l'active.
:::

Par exemple, une opportunité passe à Proposition, et la séquence « Relance de la proposition » la propose.

## Le configurer

::::steps
1. Dans l'éditeur, cliquez sur **Ajouter un déclencheur** sur la première carte.
2. Choisissez le **Type d’enregistrement** et l'**Événement** : un enregistrement est créé, ou un champ à choix unique passe à une valeur que vous choisissez.
3. Pour affiner, ajoutez des filtres sous **Seulement les enregistrements qui passent ce filtre**, par exemple un montant supérieur à 1 000.
4. Sous **Origines**, décidez si les imports et la synchronisation de la boîte mail comptent aussi.
5. Publiez la séquence.
6. En tant que propriétaire ou administrateur, rouvrez la carte et cliquez sur **Activer**.
::::

## Vérifier les correspondances

Chaque correspondance attend sous **Destinataires** que quelqu'un clique sur **Accepter et démarrer** ou **Écarter**. La personne qui a activé le déclencheur reçoit une notification dans la **Boîte de réception**.

Quand vous lui faites confiance, cliquez sur **Démarrer seul**. Chaque correspondance claire démarre alors sans vérification, et vous êtes responsable de l'exécution. Une correspondance qui demande une décision attend toujours, comme une opportunité sans personne liée.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Enregistrements existants | Seulement ceux qui changent après l'activation du déclencheur. Ceux qui correspondent déjà ne sont jamais proposés |
| Champs | Champs à choix unique seulement |
| Dates des filtres | Dates exactes. Une période glissante comme « cette semaine » n'est pas disponible |
| Nouvelle version | Commence avec son déclencheur désactivé |
| **Nouvelles inscriptions** désactivées | Le déclencheur attend |
| Boîte mail | Une exécution démarrée par un déclencheur envoie depuis la boîte mail par défaut de son responsable |
| Étapes qui se font sans personne | Demandent toujours leur propre [activation](/fr/help/sequences/let-steps-run-without-a-person) |
