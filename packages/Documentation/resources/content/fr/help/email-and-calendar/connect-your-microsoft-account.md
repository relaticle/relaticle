---
title: Connecter votre boîte mail Microsoft
description: Cliquez sur Connecter une boîte mail Microsoft sous E-mail et agenda, dans les paramètres, et Outlook et votre agenda apparaissent sur vos enregistrements.
order: 2
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 6789dd7b101e
---

Ouvrez **Paramètres de l'espace de travail**, puis **E-mail et agenda**, et cliquez sur **Connecter une boîte mail Microsoft**. Connectez-vous chez Microsoft et acceptez l'accès qu'il liste, et Relaticle importe cette boîte mail Outlook ou Microsoft 365 et son agenda en arrière-plan.

::::steps
1. Cliquez sur le nom de l'espace de travail en haut de la barre latérale et choisissez **Paramètres de l'espace de travail**.
2. Ouvrez l'onglet **E-mail et agenda**. Il s'ouvre sur **Boîtes mail**.
3. Cliquez sur **Connecter une boîte mail Microsoft**. La page **E-mails**, l'onglet **E-mails** d'un enregistrement et le panneau **Réunions** de l'**Accueil** affichent le même bouton tant qu'aucune boîte mail n'est connectée.
4. Connectez-vous chez Microsoft et acceptez l'accès qu'il liste.
5. Microsoft vous renvoie vers Relaticle. La boîte mail apparaît avec **Synchronisation** et un pourcentage, puis **Synchronisé** une fois l'import à jour.
::::

![L'onglet Boîtes mail sous E-mail et agenda, avec une boîte mail Microsoft connectée, marquée par défaut et synchronisée, au-dessus des boutons pour connecter Google et Microsoft](/help-assets/email-and-calendar/connect-your-microsoft-account-1.png)

Sur une installation auto-hébergée, le bouton apparaît une fois le client Microsoft configuré. La section [Auto-hébergement](/fr/developers/self-hosting) liste les réglages.

## Ce que Relaticle demande à Microsoft

- **Read your mail**, pour que les messages apparaissent sur vos enregistrements.
- **Send mail as you**, pour que ce que vous écrivez dans Relaticle parte de votre adresse.
- **Read and update your calendar**, pour que les réunions apparaissent et que votre réponse à une invitation atteigne votre agenda.
- **Read your profile**, pour que Relaticle sache quelle adresse a été connectée.
- **Keep this access**, pour que la synchronisation continue pendant que vous êtes déconnecté de Microsoft.

## Quels dossiers sont synchronisés

Chaque dossier de courrier est synchronisé, y compris les dossiers dans votre boîte de réception et ceux vers lesquels une règle déplace des e-mails. Relaticle exclut les dossiers Drafts, Junk Email, Deleted Items, Outbox, Clutter, Conversation History et Sync Issues, ainsi que tout dossier qu'ils contiennent.

Ce que votre espace de travail voit de chaque e-mail dépend du niveau de partage de la boîte mail, qui commence sur **Participants uniquement** dans un nouvel espace de travail. Pour partager moins, changez le niveau une fois la boîte mail connectée, comme l'explique [Choisir qui voit vos e-mails](/fr/help/email-and-calendar/choose-who-sees-your-email). Le changement s'applique aussi aux e-mails déjà synchronisés.

Une boîte mail Microsoft a les mêmes paramètres et le même menu **Gérer** qu'une boîte mail Google. Voir [Gérer une boîte mail connectée](/fr/help/email-and-calendar/connect-your-google-account#gérer-une-boîte-mail-connectée).

## Si Microsoft demande l'approbation d'un administrateur

Certaines organisations ne laissent qu'un administrateur approuver une nouvelle application. Demandez à votre administrateur Microsoft 365 d'approuver Relaticle, puis connectez de nouveau votre boîte mail. Si la ligne affiche plus tard **Reconnexion nécessaire**, cliquez sur **Reconnecter** dans le menu **Gérer** et acceptez l'accès à nouveau.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Boîtes mail par espace de travail | Votre offre peut les limiter. À la limite, les boutons laissent place à « Limite de boîtes mail atteinte » et à un bouton **Mettre à niveau** |
| Pièces jointes envoyées | Chaque fichier doit faire moins de {{ fact:email.microsoft_max_attachment_size }}, et le total permis diminue à mesure que le message s'allonge. Un e-mail plus lourd est refusé à l'envoi |
| Envoi | **Limite d'envoi par heure** et **Limite d'envoi par jour** par boîte mail. Laissées vides, elles valent {{ fact:email.default_hourly_limit }} par heure et {{ fact:email.default_daily_limit }} par jour |
| Envoi depuis les séquences | Une [séquence](/fr/help/sequences/let-steps-run-without-a-person#quand-les-e-mails-partent) de relance utilise au plus les trois quarts d'une limite que vous saisissez. Il reste ainsi de la place pour les e-mails que vous écrivez vous-même |
| Votre boîte mail | Relaticle ne modifie, ne déplace ni ne supprime jamais de messages chez Microsoft. Dans votre agenda, il ne modifie que votre propre réponse à une invitation |
| Un espace de travail | La boîte mail appartient à l'espace de travail où vous l'avez connectée. Pour l'utiliser dans un autre, connectez-la aussi là-bas |
| **Déconnecter la boîte mail** | Arrête la synchronisation et supprime l'accès que Relaticle conservait. Microsoft liste toujours Relaticle parmi les applications que vous avez approuvées, alors retirez-la dans les paramètres de votre compte Microsoft pour mettre fin à cette approbation |
