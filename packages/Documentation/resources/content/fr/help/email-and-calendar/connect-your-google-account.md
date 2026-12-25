---
title: Connecter votre boîte mail Google
description: Cliquez sur Connecter une boîte mail Google sous E-mail et agenda, dans les paramètres, et Gmail et votre agenda Google apparaissent sur vos enregistrements.
order: 1
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-microsoft-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 7e76453318db
---

Ouvrez **Paramètres de l'espace de travail**, puis **E-mail et agenda**, et cliquez sur **Connecter une boîte mail Google**. Accordez les autorisations indiquées par Google, et Relaticle importe cette boîte mail et son agenda en arrière-plan pendant que vous continuez à travailler.

::::steps
1. Cliquez sur le nom de l'espace de travail en haut de la barre latérale et choisissez **Paramètres de l'espace de travail**.
2. Ouvrez l'onglet **E-mail et agenda**. Il s'ouvre sur **Boîtes mail**.
3. Cliquez sur **Connecter une boîte mail Google**. La page **E-mails**, l'onglet **E-mails** d'un enregistrement et le panneau **Réunions** de l'**Accueil** affichent le même bouton tant qu'aucune boîte mail n'est connectée.
4. Choisissez le compte chez Google et autorisez l'accès qu'il liste.
5. Google vous renvoie vers Relaticle. La boîte mail apparaît avec **Synchronisation** et un pourcentage, puis **Synchronisé** une fois l'import à jour.
::::

![L'onglet Boîtes mail sous E-mail et agenda, avec une boîte mail Google connectée, marquée par défaut et synchronisée, au-dessus des boutons pour connecter Google et Microsoft](/help-assets/email-and-calendar/connect-your-google-account-1.png)

## Ce que Relaticle demande à Google

- **Read your email**, pour que les messages apparaissent sur vos enregistrements.
- **Send email**, pour que ce que vous écrivez dans Relaticle parte de votre adresse.
- **See and change your calendar events**, pour que les réunions apparaissent et que votre réponse à une invitation atteigne votre agenda.

Le premier import couvre toute la boîte mail. Il ignore vos brouillons et les catégories Gmail Promotions, Social, Forums et Updates. Les messages de formulaires de contact classés dans Updates ces 90 derniers jours sont tout de même importés. Ensuite, les nouveaux e-mails et événements continuent d'arriver.

Ce que votre espace de travail voit de chaque e-mail dépend du niveau de partage de la boîte mail. Un nouvel espace de travail commence sur **Participants uniquement**. Pour partager moins, changez le niveau une fois la boîte mail connectée, comme l'explique [Choisir qui voit vos e-mails](/fr/help/email-and-calendar/choose-who-sees-your-email). Le changement s'applique aussi aux e-mails déjà synchronisés.

## Gérer une boîte mail connectée

Cliquez sur la ligne de la boîte mail pour ouvrir ses paramètres, qui ont trois onglets :

- **Général** contient **Partage des e-mails**, **Synchroniser la boîte de réception**, **Synchroniser les envoyés**, **Limite d'envoi par heure** et **Limite d'envoi par jour**.
- **Liste de blocage de cette boîte mail** masque les e-mails d'adresses et de domaines dans cette seule boîte mail.
- **Signatures** contient les signatures des e-mails que vous envoyez depuis cette boîte mail.

Le menu **Gérer** en fin de ligne propose **Définir par défaut**, **Reconnecter** et **Déconnecter la boîte mail**. **Définir par défaut** choisit la boîte mail depuis laquelle l'éditeur envoie quand vous en avez plusieurs.

Si la ligne affiche **Reconnexion nécessaire**, Google n'accepte plus l'accès enregistré. Cliquez sur **Reconnecter** dans le menu **Gérer** et autorisez l'accès à nouveau.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Boîtes mail par espace de travail | Votre offre peut les limiter. À la limite, les boutons laissent place à « Limite de boîtes mail atteinte » et à un bouton **Mettre à niveau** |
| Envoi | **Limite d'envoi par heure** et **Limite d'envoi par jour** par boîte mail. Laissées vides, elles valent {{ fact:email.default_hourly_limit }} par heure et {{ fact:email.default_daily_limit }} par jour |
| Envoi depuis les séquences | Une [séquence](/fr/help/sequences/let-steps-run-without-a-person#quand-les-e-mails-partent) de relance utilise au plus les trois quarts d'une limite que vous saisissez. Il reste ainsi de la place pour les e-mails que vous écrivez vous-même |
| Votre boîte mail | Relaticle ne modifie, n'étiquette ni ne supprime jamais de messages chez Google. Dans votre agenda, il ne modifie que votre propre réponse à une invitation |
| Un espace de travail | La boîte mail appartient à l'espace de travail où vous l'avez connectée. Pour l'utiliser dans un autre, connectez-la aussi là-bas |
| **Déconnecter la boîte mail** | Arrête la synchronisation, supprime l'accès que Relaticle conservait et retire les signatures et la liste de blocage de la boîte mail. Relaticle demande aussi à Google de révoquer son autorisation, sauf si le même compte Google reste connecté dans un autre espace de travail |
