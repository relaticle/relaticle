---
title: Lire et répondre aux e-mails d'un enregistrement
description: Ouvrez l'onglet E-mails d'une entreprise, personne ou opportunité pour lire les e-mails visibles, puis répondez, transférez ou écrivez depuis cet onglet.
order: 3
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/send-email-to-many-people, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/request-access-to-an-email]
source: 8f213fc99d1e
---

Ouvrez une entreprise, une personne ou une opportunité et cliquez sur son onglet **E-mails** pour lire ses conversations synchronisées, dans la mesure où le niveau de partage de chaque boîte mail le permet. Ouvrez un e-mail et cliquez sur **Répondre**, **Répondre à tous** ou **Transférer**, ou cliquez sur **Rédiger un e-mail** en haut de l'enregistrement pour en écrire un nouveau.

::::steps
1. Ouvrez l'enregistrement et cliquez sur son onglet **E-mails**. **Rechercher des e-mails…** filtre la liste.
2. Cliquez sur une ligne pour ouvrir l'e-mail. La vue affiche l'expéditeur et les destinataires, ainsi que le message et les pièces jointes quand votre accès le permet.
3. Cliquez sur **Répondre**, **Répondre à tous** ou **Transférer**.
4. Écrivez votre message et cliquez sur **Envoyer l'e-mail**. « E-mail en file d'attente » apparaît avec **Annuler** pendant {{ fact:email.undo_seconds }} secondes, puis l'e-mail part de votre boîte mail dès que vos limites d'envoi le permettent.
::::

![L'onglet E-mails d'une personne avec quatre conversations, deux entièrement visibles et deux venant de la boîte mail d'un autre membre avec un bouton pour demander l'accès](/help-assets/email-and-calendar/read-and-reply-to-email-1.png)

## Ce qu'affiche une ligne

Chaque ligne affiche l'objet, les participants, la première ligne et la boîte mail par laquelle l'e-mail est arrivé, sous la forme **via** et un nom. Relaticle place un e-mail sur une personne dont l'adresse e-mail y figure, et sur une entreprise dont le domaine y figure.

Une ligne venant de la boîte mail d'un autre membre n'affiche que ce que ce membre partage. Un objet masqué apparaît comme **(objet masqué)**, et **Demander l'accès à** suivi de son nom lui en demande davantage. Voir [Demander l'accès à un e-mail d'un membre](/fr/help/email-and-calendar/request-access-to-an-email).

Sur vos propres e-mails, la vue propose aussi **Partage**, qui définit qui peut voir cet e-mail, et **Résumer la conversation**, qui rédige un résumé par IA quand vous pouvez voir le message.

## Écrire un nouvel e-mail

Cliquez sur **Rédiger** dans l'onglet **E-mails**, ou sur **Rédiger un e-mail** en haut de l'enregistrement. **À** commence avec l'adresse e-mail de la personne. Sur une entreprise, c'est une personne de cette entreprise, et sur une opportunité, son **Interlocuteur**. Le champ reste vide s'il n'y en a pas.

- **De** choisit la boîte mail connectée depuis laquelle envoyer. **Cc** et **Cci** ajoutent leurs champs.
- **Insérer une variable** ajoute une variable de fusion : **Full name**, **Company**, **Phone number**, **Job title**, **LinkedIn** ou **Today's date**.
- **Joindre des fichiers**, **Signature** et **Utiliser un modèle** se trouvent sous le message.

Si vous fermez l'éditeur avant d'envoyer, le message est enregistré comme brouillon. Sans boîte mail connectée, **Rédiger un e-mail** ouvre **E-mail et agenda** pour que vous en connectiez une.

## Ajouter une signature

Dans l'éditeur, cliquez sur **Signature**, puis sur **Nouvelle signature**. Saisissez un **Nom de la signature** et la **Signature**, et activez **Utiliser comme signature par défaut** pour l'ajouter à chaque e-mail de cette boîte mail. L'onglet **Signatures** de la boîte mail, dans **Paramètres de l'espace de travail**, les liste et les modifie aussi.

## Suivre ce que vous avez envoyé

**E-mails** dans la barre latérale a trois onglets pour vos propres e-mails sortants :

- **Brouillons** : les messages fermés avant l'envoi. **Continuer la rédaction** en rouvre un.
- **Boîte d'envoi** : les e-mails qui attendent de partir, sous **En file d'attente**, **Programmés**, **Envoi en cours**, **Échoués** et **Envoyés ces dernières 24 heures**. **Annuler** arrête un e-mail en file d'attente, **Reprogrammer** change son heure dans **Envoyer le**, et **Réessayer** renvoie un e-mail échoué. Les e-mails qu'une [séquence](/fr/help/sequences/let-steps-run-without-a-person) envoie depuis votre boîte mail attendent ici aussi. Si vous en annulez un, la séquence se met en pause pour cette personne.
- **Modèles** : des messages enregistrés pour être réutilisés.

Si l'éditeur affiche « Relaticle ne peut pas encore envoyer depuis cette boîte mail. », la boîte mail a été connectée sans droit d'envoi. Cliquez sur **Accorder l'autorisation** et autorisez-le chez Google ou Microsoft.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Objet | Obligatoire, jusqu'à {{ fact:email.subject_max_length }} caractères |
| Message | Obligatoire. Envoyer un message vide affiche « Écrivez un message avant d'envoyer. » |
| Pièces jointes | Chaque fichier jusqu'à {{ fact:email.max_attachment_size }}, toutes ensemble jusqu'à {{ fact:email.max_attachments_total }}. Une boîte mail Microsoft autorise moins, voir [Connecter votre boîte mail Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account#limites-et-ce-qui-nest-pas-possible) |
| Annuler | {{ fact:email.undo_seconds }} secondes après **Envoyer l'e-mail**. Ensuite, **Annuler** dans la **Boîte d'envoi** l'arrête tant qu'il attend encore |
| Boîte d'envoi | Jusqu'à {{ fact:email.max_queued }} de vos e-mails peuvent attendre en même temps, programmés compris. Au-delà, l'envoi affiche « Impossible de mettre l'e-mail en file d'attente » |
| **Nom de la signature** | Jusqu'à {{ fact:email.signature_name_max_length }} caractères |
| E-mails d'un autre membre | Seulement au niveau qu'il partage. Vous ne pouvez pas répondre depuis une boîte mail qui n'est pas la vôtre |
