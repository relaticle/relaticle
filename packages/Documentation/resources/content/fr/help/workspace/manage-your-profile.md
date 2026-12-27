---
title: Gérer votre profil
description: Ouvrez Paramètres dans le menu de votre avatar pour changer nom, e-mail, photo, langue, mot de passe et méthodes de connexion, dans chaque espace.
order: 4
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/tasks-and-notes/work-with-tasks]
source: '927e40852378'
---

Ouvrez **Paramètres** dans le menu de votre avatar pour changer votre nom, votre e-mail, votre photo, votre fuseau horaire, votre langue, votre mot de passe et vos méthodes de connexion. Ces paramètres vous appartiennent et non à un espace de travail, ils s'appliquent donc dans chaque espace de travail que vous rejoignez.

::::steps
1. Cliquez sur votre avatar en haut à droite, puis sur **Paramètres**. L'onglet **Profil** s'ouvre.
2. Modifiez **Photo**, **Nom**, **E-mail**, **Fuseau horaire** ou **Langue**.
3. Cliquez sur **Enregistrer**.
::::

## Informations de profil

Recadrez une nouvelle photo dans l'éditeur, ou cliquez sur **Supprimer la photo** pour revenir à vos initiales. Pour une nouvelle adresse e-mail, vous confirmez votre identité, puis un lien de vérification est envoyé à la nouvelle adresse. Le changement s'applique quand vous ouvrez ce lien.

**Fuseau horaire** détermine l'affichage de chaque date et heure dans l'application pour vous, et chaque membre garde le sien. **Langue** définit la langue de l'application, de vos e-mails et de vos notifications.

Dans l'onglet **Apparence**, à côté de **Profil**, vous choisissez un **Thème** clair, sombre ou système et une **Couleur d'accentuation** pour le navigateur que vous utilisez.

## Mot de passe

Dans l'onglet **Sécurité**, saisissez un **Nouveau mot de passe**, confirmez-le, cliquez sur **Enregistrer** et confirmez votre identité. Un compte qui se connecte uniquement avec Google ou Microsoft affiche **Définir un mot de passe** au même endroit. Changer ou réinitialiser votre mot de passe déconnecte vos autres appareils. Après une réinitialisation, Relaticle vous envoie par e-mail les autres méthodes de connexion de votre compte.

## Clés d'accès

Une clé d'accès vous connecte avec Face ID, Touch ID ou le verrouillage d'écran de votre appareil au lieu d'un mot de passe. **Clés d'accès** liste les vôtres, avec la date d'ajout et de dernière utilisation de chacune.

**Ajouter une clé d'accès** confirme votre identité, puis passe la main à votre navigateur ou gestionnaire de mots de passe, qui crée la clé. Relaticle la nomme d'après l'authentificateur qu'il reconnaît, et **Renommer** lui donne plutôt le nom de l'appareil. **Supprimer** retire une clé d'accès de votre compte, mais pas votre dernière méthode de connexion. Ajoutez d'abord une autre clé d'accès, définissez un mot de passe ou associez Google ou Microsoft.

À votre prochaine connexion, saisissez votre e-mail et continuez, et la demande de clé d'accès apparaît d'elle-même.

## Comptes de connexion

**Comptes de connexion** affiche les comptes Google et Microsoft qui ouvrent votre compte Relaticle. **Ajouter la connexion avec Google** et **Ajouter la connexion avec Microsoft** confirment votre identité, puis vous laissent choisir un compte. Vous pouvez en associer plusieurs, par exemple un compte Google personnel et un compte professionnel.

Changer votre e-mail ne change pas ces comptes. Si votre nouvelle adresse a son propre compte Google, associez-le ici avant de vous connecter avec. **Dissocier** empêche un compte de vous connecter, mais votre dernière méthode de connexion reste. Relaticle vous envoie un e-mail chaque fois qu'un compte est associé ou dissocié.

Ces comptes servent uniquement à vous connecter. Pour synchroniser une boîte mail, [connectez votre compte Google](/fr/help/email-and-calendar/connect-your-google-account) dans **Paramètres de l'espace de travail**.

Si vous ne pouvez plus utiliser votre compte Google ou Microsoft, saisissez votre e-mail sur la page de connexion et choisissez **Réinitialiser le mot de passe**.

## Confirmer que c'est vous

Les modifications sensibles vous demandent de confirmer votre identité avec une clé d'accès, votre mot de passe, ou Google ou Microsoft si c'est ainsi que vous vous connectez. Avec un mot de passe ou un fournisseur, vous saisissez aussi un code d'authentification quand l'authentification à deux facteurs est activée.

## Authentification à deux facteurs

Sous **Authentification à deux facteurs**, cliquez sur **Activer**, confirmez votre identité, scannez le code avec votre application d'authentification et saisissez son code à six chiffres. Enregistrez vos codes de récupération avant de fermer la boîte de dialogue.

Se connecter avec une clé d'accès compte comme authentification à deux facteurs. Tant qu'elle est activée, se connecter avec un mot de passe, Google ou Microsoft demande aussi un code d'authentification, et un code de récupération le remplace si vous n'avez pas accès à l'application.

## Sessions du navigateur

**Sessions du navigateur** liste les appareils et navigateurs sur lesquels vous êtes connecté, avec leur dernière activité. **Déconnecter les autres sessions du navigateur** les déconnecte tous sauf l'appareil que vous utilisez. Si vous avez oublié de vous déconnecter sur un ordinateur partagé, lancez la déconnexion depuis un autre appareil.

Sur une installation auto-hébergée qui garde les sessions dans Redis, cette déconnexion ne peut pas mettre fin aux autres sessions. Chacune prend fin après deux heures d'inactivité, la durée de session par défaut, alors changez votre mot de passe pour déconnecter un appareil tout de suite.

## Notifications

L'onglet **Notifications** active ou désactive le résumé quotidien des tâches en retard et à échéance aujourd'hui, et choisit des alertes dans l'application ou par e-mail pour les assignations de tâches, les demandes d'accès aux e-mails et les e-mails partagés. [Créer et assigner une tâche](/fr/help/tasks-and-notes/work-with-tasks) explique les alertes de tâches.

## Supprimer votre compte

Pour demander la suppression de votre compte, écrivez à [privacy@relaticle.com](mailto:privacy@relaticle.com) ou [contactez-nous](/fr/contact). Pour une installation auto-hébergée, contactez la personne qui la gère.

Quand **Supprimer le compte** apparaît en bas de **Profil**, vous pouvez programmer la suppression vous-même. Saisissez l'e-mail de votre compte, confirmez votre identité, et la suppression est programmée {{ fact:deletion.grace_days }} jours plus tard. Connectez-vous pendant ce temps et choisissez **Conserver mon compte** pour l'annuler.

Après ce délai, votre compte est supprimé définitivement, avec chaque espace de travail dont vous êtes propriétaire et ses enregistrements. Les enregistrements que vous avez ajoutés dans les espaces de travail d'autres personnes sont conservés.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Nom | Ne peut pas contenir de lien web. Un simple domaine comme `acme.com` est accepté |
| Nouvel e-mail | Ne s'applique qu'une fois ouvert le lien de vérification envoyé à cette adresse |
| Dernière méthode de connexion | Ne peut pas être supprimée. Ajoutez d'abord une clé d'accès, définissez un mot de passe ou associez Google ou Microsoft |
| **Supprimer le compte** | N'apparaît que si l'installation a activé la fonction. Sinon, écrivez-nous ou contactez-nous |
| Espaces de travail avec d'autres membres dont vous êtes propriétaire | Bloquent la suppression du compte jusqu'à ce que vous retiriez les membres ou supprimiez ces espaces de travail |
| Espace de travail sur une offre facturée par Relaticle | Bloque la suppression du compte jusqu'à ce que nous mettions fin à l'offre |
| Délai avant suppression | {{ fact:deletion.grace_days }} jours |
