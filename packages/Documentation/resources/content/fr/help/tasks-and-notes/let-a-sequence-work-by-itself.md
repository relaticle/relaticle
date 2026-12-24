---
title: Laisser une séquence travailler seule
description: Une séquence peut ajouter des notes, changer des champs, envoyer des e-mails ou démarrer seule. Un propriétaire ou un administrateur l'autorise d'abord.
order: 5
updated: "2026-12-24"
related: [help/tasks-and-notes/follow-up-with-a-sequence, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: aed15cca7c55
---

Une séquence crée des tâches pour des personnes tant qu'un propriétaire ou un administrateur n'autorise pas plus. Ouvrez ses **Paramètres** et cliquez sur le bouton pour activer la version sous **Travail sans personne**, et elle pourra aussi ajouter des notes, changer des champs et envoyer des e-mails.

:::who
{{ fact:roles.can.members.manage }} Les membres peuvent préparer les étapes et le déclencheur, et chaque personne autorise sa propre boîte mail.
:::

## Ce qui demande une activation

| Étape | Ce qu'elle fait une fois active |
|---|---|
| **Note** | Ajoute une note à l'enregistrement inscrit |
| **Modification de la fiche** | Renseigne ou vide des champs d'une entreprise, d'une personne ou d'une opportunité |
| **Brouillon d’e-mail** | Prépare l'e-mail, puis attend que son expéditeur approuve ce message exact |
| **E-mail automatique** | Envoie l'e-mail sans autre clic |

Les étapes **Note** et **Modification de la fiche** s'ajoutent dans l'éditeur. L'éditeur ajoute les e-mails comme rappels. Pour en changer un, ouvrez la séquence, cliquez sur **Demander à Rela** et dites "envoie l'étape 2 automatiquement" ou "prépare l'étape 2 comme brouillon que j'approuverai". Rela est l'assistant IA intégré et ne peut rien activer.

## Activer une version

::::steps
1. Publiez la séquence.
2. Ouvrez **Paramètres** et lisez **Travail sans personne**. Chaque étape y figure, avec son moment, son texte et qui peut être inscrit.
3. En tant que propriétaire ou administrateur, cliquez sur **Activer la version** avec son numéro.
4. Si la séquence envoie des e-mails, chaque responsable d'inscriptions clique sur **Autoriser ma boîte** sur la même page.
::::

D'ici là, ces étapes sont retenues et rien n'est envoyé. Les tâches de rappel continuent normalement. Une nouvelle version demande sa propre activation, car ses étapes ont pu changer.

Pour retirer l'autorisation, cliquez sur **Révoquer** : ces étapes s'arrêtent pour tous les enregistrements de cette version. **Ne plus autoriser** n'arrête que les e-mails d'une boîte mail.

## Comment l'e-mail est envoyé

Un e-mail part de la boîte mail du responsable de l'inscription, pendant les jours et horaires actifs des **Paramètres**. Il contient un lien de désabonnement. Pour une étape **Brouillon d’e-mail**, l'expéditeur ouvre **Destinataires**, lit le message et clique sur **Approuver et mettre en file d’attente**.

Une étape est retenue, avec le motif affiché, quand une vérification échoue. Par exemple, une boîte mail déconnectée, une valeur manquante ou une adresse désabonnée. Corrigez la cause, puis le responsable clique sur **Vérifier de nouveau**.

Si votre fournisseur de messagerie ne confirme pas un e-mail, Relaticle ne le renvoie jamais seul. Regardez dans votre dossier **Envoyés**, puis marquez-le comme envoyé ou envoyez-le de nouveau.

## Adresses supprimées des envois

Une adresse est supprimée des envois quand la personne se désabonne, quand son e-mail est rejeté définitivement, ou quand vous choisissez **Enregistrer le désabonnement** dans le menu **Plus d’actions** d'un parcours. Aucune séquence de l'espace de travail ne lui écrit plus. Un rappel devient toujours une tâche, avec un avis.

Dans **Séquences**, cliquez sur **Adresses supprimées des envois** pour voir la liste ou en ajouter une. Un propriétaire ou un administrateur peut **lever** cette suppression.

## Démarrer avec un déclencheur

Un déclencheur propose un enregistrement quand il est créé, ou quand un champ à choix unique passe à une valeur que vous choisissez. Par exemple, une opportunité passe à Proposition, et la séquence "Relance de la proposition" la propose.

::::steps
1. Dans l'éditeur, cliquez sur **Ajouter un déclencheur** sur la première carte.
2. Choisissez le **Type d’enregistrement** et l'**Événement**. Sous **Origines**, décidez si les imports et la synchronisation de la boîte mail comptent aussi.
3. Publiez la séquence.
4. En tant que propriétaire ou administrateur, rouvrez la carte et cliquez sur **Activer**.
::::

Chaque correspondance attend alors sous **Destinataires** que quelqu'un clique sur **Accepter et démarrer** ou **Écarter**. Quand vous lui faites confiance, cliquez sur **Démarrer seul** : chaque correspondance claire démarre sans vérification, et vous êtes responsable du parcours. Une correspondance qui demande une décision attend toujours.

## Quand une valeur a changé entre-temps

Une étape **Modification de la fiche** n'écrase jamais une valeur que quelqu'un a modifiée après le début du parcours. Elle montre la valeur à l'inscription, la valeur actuelle et celle qu'elle mettrait. Le responsable de l'inscription clique sur **Appliquer la modification** ou passe l'étape.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| E-mail | Demande une boîte mail [Google](/fr/help/email-and-calendar/connect-your-google-account) ou [Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account) connectée et capable d'envoyer |
| Type d'e-mail dans l'éditeur | Y est affiché, mais se change avec Rela, l'API ou un assistant IA connecté |
| Appels et tâches | Toujours faits par une personne |
| Déclencheurs | Seulement les enregistrements qui changent après l'activation du déclencheur. Ceux qui correspondent déjà ne sont jamais proposés |
| Champs du déclencheur | Champs à choix unique seulement |
| Filtres du déclencheur | Se définissent en demandant à Rela. L'éditeur peut seulement en retirer un |
| Modification de la fiche | Ne supprime et ne crée jamais un enregistrement |
| Nouvelle version | Commence non activée et avec son déclencheur désactivé |
| Un propriétaire ou un administrateur part | Ce qu'il a activé s'arrête jusqu'à ce qu'un autre propriétaire ou administrateur le vérifie |
