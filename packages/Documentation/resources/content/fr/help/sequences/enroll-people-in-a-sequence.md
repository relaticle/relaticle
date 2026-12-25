---
title: Inscrire des personnes à une séquence
description: Démarrez une séquence publiée pour une personne ou jusqu'à mille. Choisissez la boîte mail qui envoie et le jour de départ, et vérifiez d'abord les dates.
order: 2
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/let-steps-run-without-a-person]
source: 794cb523f9ce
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
- Demandez à Rela, l'assistant IA intégré, par exemple « inscris Maya Brooks à la relance après démo ».

Un enregistrement peut être une personne, une entreprise ou une opportunité. Pour une entreprise ou une opportunité, vous choisissez qui reçoit les e-mails.

![La fenêtre d'inscription avec deux personnes prêtes. Les champs Envoyer depuis et Commencer le se trouvent en haut, et le plan d'une personne montre la date de chaque étape](/help-assets/sequences/enroll-people-in-a-sequence-1.png)

## Choisir la boîte mail et le jour

**Envoyer depuis** apparaît quand la séquence envoie des e-mails. La liste contient vos propres boîtes mail et celles des collègues qui ont autorisé cette séquence.

Si vous choisissez la boîte mail d'un collègue, ce collègue devient responsable des personnes que vous inscrivez. Leurs réponses, les brouillons et les tâches lui reviennent.

Si la boîte mail qu'il vous faut n'y est pas encore, demandez-la avec le bouton qui porte le nom du collègue, par exemple **Demander à Sofia**. Votre collègue trouve la question dans sa **Boîte de réception**, sous **Demandes**, et clique sur **Autoriser** ou **Refuser**. Une fois l'autorisation donnée, tous ceux qui peuvent inscrire des personnes à cette séquence peuvent envoyer depuis cette boîte mail, jusqu'à ce que votre collègue [y mette fin](/fr/help/sequences/let-steps-run-without-a-person#autoriser-une-boîte-mail).

**Commencer le** fixe le jour où la séquence commence. C'est aujourd'hui, sauf si vous choisissez une date ultérieure.

## Vérifier le plan

La fenêtre liste les enregistrements d'un côté et le plan de l'enregistrement choisi de l'autre. Vous pouvez changer le texte ou une attente pour cet enregistrement seul. Une étape qui se fait sans personne ne peut pas y être changée.

| Statut | Signification |
|---|---|
| **Prête** | Commence quand vous cliquez sur **Inscrire** |
| **À vérifier** | Il vous reste un choix à faire, comme la personne ou l'adresse e-mail |
| **Ignorée** | Ne peut pas commencer maintenant. Le motif est affiché |

Si une personne n'a qu'une adresse e-mail, elle est choisie pour vous. Si elle en a plusieurs, cliquez sur **Choisir une adresse** et prenez-en une. Avec **Aucune adresse**, les étapes d'e-mail que Relaticle enverrait sont retenues.

Si la personne a déjà des relances ouvertes dans une autre séquence, la nouvelle exécution attend que son responsable clique sur **Démarrer quand même**.

## Démarrer une longue liste

Dans une liste, affichez jusqu'à 100 lignes par page et cochez la case du haut pour toutes les sélectionner. Passez à la page suivante et cochez-la là aussi. Votre sélection est conservée d'une page à l'autre.

Si vous sélectionnez plus de {{ fact:sequences.max_records }} enregistrements, la fenêtre ne demande que la séquence, la boîte mail et le jour. Elle indique aussi le jour où part le premier e-mail à la dernière personne, car les e-mails partent à quelques minutes d'intervalle.

Cliquez sur **Inscrire**. Les personnes prêtes démarrent en arrière-plan, et vous pouvez fermer la fenêtre. À la fin, vous voyez combien ont démarré, combien demandent un choix et combien ont été ignorées.

Cliquez sur **Vérifier** pour régler celles qui demandent un choix, {{ fact:sequences.max_records }} à la fois. Si vous avez fermé la fenêtre, vous les retrouvez sous **Destinataires** dans la séquence. Vous seul les y voyez, pendant {{ fact:sequences.review_days }} jours.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Enregistrements à la fois | Jusqu'à {{ fact:sequences.max_selection }} depuis une liste. Dans la séquence elle-même, jusqu'à {{ fact:sequences.max_records }} |
| Entreprises | Une entreprise a besoin d'une personne liée avant de pouvoir commencer |
| Même enregistrement deux fois | Une seule exécution ouverte par séquence. Une fois terminée, **Recommencer** en démarre une nouvelle |
| Inscriptions en cours | Gardent la version avec laquelle elles ont commencé. Publier ne change que les nouvelles |
| **Nouvelles inscriptions** désactivées | Empêche de nouveaux enregistrements de commencer. Ceux en cours continuent, sauf si vous les arrêtez aussi |
| Rela | Inscrit jusqu'à {{ fact:sequences.max_records }} enregistrements à la fois, depuis votre propre boîte mail uniquement. Une exécution qui envoie des e-mails d'elle-même a son propre bouton d'approbation, distinct du reste du plan |
