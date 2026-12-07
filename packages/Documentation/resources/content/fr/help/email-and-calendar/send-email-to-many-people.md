---
title: Envoyer un e-mail à plusieurs personnes
description: Sélectionnez des personnes ou des entreprises, cliquez sur Envoyer un e-mail et écrivez un message. Chaque personne reçoit sa propre copie avec ses variables.
order: 4
updated: "2026-12-06"
related: [help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/connect-your-google-account, help/records/people-records]
source: 8987434b1d26
---

Cochez des personnes ou des entreprises dans leur liste et cliquez sur **Envoyer un e-mail** pour écrire un message envoyé à chaque personne séparément. Jusqu'à {{ fact:email.max_queued }} de vos e-mails peuvent attendre à la fois, et ils partent au plus à {{ fact:email.default_hourly_limit }} par heure et {{ fact:email.default_daily_limit }} par jour, sauf limites modifiées.

::::steps
1. Ouvrez **Personnes** ou **Entreprises**.
2. Cochez les enregistrements à contacter.
3. Cliquez sur **Envoyer un e-mail** dans la barre qui apparaît. Si vous choisissez des entreprises, l'e-mail part vers les personnes de ces entreprises.
4. L'éditeur s'ouvre en **Nouvel e-mail en masse** avec les destinataires listés. **Ajouter des destinataires** en ajoute d'autres.
5. Écrivez l'**Objet** et le message. **Insérer une variable** ajoute une variable comme **Full name** ou **Company**, remplie pour chaque personne.
6. Cliquez sur **Envoyer les e-mails**. Le bouton indique combien partiront, et « E-mail en masse en file d'attente » le confirme.
::::

Personne ne voit les autres destinataires. **Envoyer un e-mail** apparaît dans la barre dès que vous avez une boîte mail connectée qui peut envoyer.

Vous pouvez aussi partir de n'importe quel nouvel e-mail : activez **Envoi en masse** dans l'éditeur et ajoutez-y les destinataires.

## Réutiliser un message avec un modèle

Écrivez le message, puis cliquez sur **Utiliser un modèle** et **Enregistrer comme modèle** dans l'éditeur. Saisissez un **Nom du modèle** et activez **Partager avec l'espace de travail** pour que tout le monde puisse l'utiliser. **Modèles** sous **E-mails** les liste, et **Nouveau modèle** permet d'en créer un de zéro.

## Suivre l'envoi

Un envoi en masse attend dans votre boîte d'envoi et part au rythme des limites d'envoi, donc un gros envoi peut prendre des heures. Ouvrez **E-mails**, puis **Boîte d'envoi**, pour le suivre. Sélectionnez des e-mails et cliquez sur **Annuler la sélection** pour arrêter ce qui n'est pas encore parti. Pour changer les limites, cliquez sur la boîte mail dans **Paramètres de l'espace de travail**, **E-mail et agenda**, et définissez-les dans **Général**. Une limite vide reprend la valeur par défaut.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Qui le reçoit | La première adresse e-mail de chaque personne, une fois par adresse. Les personnes sans adresse sont ignorées, et « Certains destinataires ont été ignorés » indique combien |
| Personne à qui envoyer | « Aucun destinataire valide » apparaît quand aucune des personnes sélectionnées n'a d'adresse e-mail |
| Rythme d'envoi | {{ fact:email.default_hourly_limit }} par heure et {{ fact:email.default_daily_limit }} par jour par boîte mail, sauf si vous définissez les vôtres |
| Taille d'un envoi | Jusqu'à {{ fact:email.max_queued }} de vos e-mails peuvent attendre en même temps dans la boîte d'envoi. Un envoi en masse qui dépasserait ce nombre n'est pas mis en file d'attente du tout, et « Impossible de mettre l'e-mail en file d'attente » en donne la raison |
| Pièces jointes | Les mêmes pour chaque copie. Chaque fichier jusqu'à {{ fact:email.max_attachment_size }}, toutes ensemble jusqu'à {{ fact:email.max_attachments_total }}. Une boîte mail Microsoft autorise moins, voir [Connecter votre boîte mail Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account#limites-et-ce-qui-nest-pas-possible) |
| Objet | Obligatoire, jusqu'à {{ fact:email.subject_max_length }} caractères |
| **Nom du modèle** | Jusqu'à {{ fact:email.template_name_max_length }} caractères |
| Annuler | Un envoi en masse n'offre pas d'annulation immédiate. Annulez dans la **Boîte d'envoi** ce qui est encore en file d'attente |
