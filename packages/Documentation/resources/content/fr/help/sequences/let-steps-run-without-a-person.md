---
title: Laisser des étapes se faire sans personne
description: Une séquence peut envoyer des e-mails, ajouter des notes ou changer des champs seule. Un propriétaire ou un administrateur autorise chaque version.
order: 4
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: 58caed9b6e94
---

Publiez la séquence, ouvrez ses **Paramètres** et cliquez sur **Activer la version 1** sous **Travail sans personne**. D'ici là, ces étapes sont retenues et rien n'est envoyé.

:::who
{{ fact:roles.can.members.manage }} Les membres peuvent préparer les étapes, et chaque personne autorise sa propre boîte mail.
:::

## Ce qui demande une activation

| Étape | Ce qu'elle fait une fois active |
|---|---|
| **Note** | Ajoute une note à l'enregistrement inscrit |
| **Modification de la fiche** | Renseigne ou vide des champs d'une entreprise, d'une personne ou d'une opportunité |
| E-mail réglé sur **Brouillon à vérifier** | Prépare l'e-mail, puis attend que son expéditeur approuve ce message exact |
| E-mail réglé sur **Envoyer automatiquement** | Envoie l'e-mail sans autre clic |

Vous le choisissez pour chaque étape d'e-mail dans l'éditeur, sous **À l’échéance**. Chaque e-mail commence en **Prévenir une personne**.

## Activer une version

::::steps
1. Publiez la séquence.
2. Ouvrez **Paramètres** et lisez **Travail sans personne**. Chaque étape y figure, avec son moment, son texte et qui peut être inscrit.
3. En tant que propriétaire ou administrateur, cliquez sur **Activer la version 1**. Le numéro est celui de la version publiée.
4. Si la séquence envoie des e-mails, chaque responsable d'inscriptions clique sur **Autoriser ma boîte** sur la même page.
::::

Entre-temps, les tâches de rappel continuent normalement. Une nouvelle version demande sa propre activation, car ses étapes ont pu changer.

Pour retirer l'autorisation, cliquez sur **Révoquer** : ces étapes s'arrêtent pour tous les enregistrements de cette version. **Ne plus autoriser** n'arrête que les e-mails d'une boîte mail.

## Comment l'e-mail est envoyé

Un e-mail part de la boîte mail du responsable de l'inscription, pendant les jours et horaires actifs des **Paramètres**. Il contient un lien de désabonnement, et les applications de messagerie qui le permettent affichent leur propre bouton de désabonnement.

Pour une étape **Brouillon à vérifier**, l'expéditeur ouvre **Destinataires**, lit le message et clique sur **Approuver et mettre en file d’attente**.

Une étape est retenue, avec le motif affiché, quand une vérification échoue. Par exemple, une boîte mail déconnectée, une valeur manquante ou une adresse désabonnée. Corrigez la cause, puis le responsable clique sur **Vérifier de nouveau**.

Si votre fournisseur de messagerie ne confirme pas un e-mail, Relaticle ne le renvoie jamais seul. Regardez dans votre dossier **Envoyés**, puis marquez-le comme envoyé ou envoyez-le de nouveau.

## Adresses supprimées des envois

Aucune séquence de l'espace de travail n'écrit à une adresse supprimée des envois. Un rappel pour elle devient toujours une tâche, avec un avis.

| Motif | Peut-on lever la suppression ? |
|---|---|
| La personne a cliqué sur le lien de désabonnement | Non |
| Vous avez choisi **Enregistrer le désabonnement** dans le menu **Plus d’actions** d'un parcours | Oui, un propriétaire ou un administrateur |
| Son e-mail a été rejeté définitivement | Oui, un propriétaire ou un administrateur |

Dans **Séquences**, cliquez sur **Adresses supprimées des envois** pour voir la liste, ajouter une adresse ou en **Lever** une.

## Quand une valeur a changé entre-temps

Une étape **Modification de la fiche** n'écrase jamais une valeur que quelqu'un a modifiée après le début du parcours. Elle montre la valeur à l'inscription, la valeur actuelle et celle qu'elle mettrait. Le responsable de l'inscription clique sur **Appliquer la modification** ou passe l'étape.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| E-mail | Demande une boîte mail [Google](/fr/help/email-and-calendar/connect-your-google-account) ou [Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account) connectée et capable d'envoyer |
| Appels et tâches | Toujours faits par une personne |
| Modification de la fiche | Ne supprime et ne crée jamais un enregistrement |
| Rela et les assistants IA connectés | Peuvent préparer ces étapes, mais pas les activer |
| Un propriétaire ou un administrateur part | Ce qu'il a activé s'arrête jusqu'à ce qu'un autre propriétaire ou administrateur le vérifie |
