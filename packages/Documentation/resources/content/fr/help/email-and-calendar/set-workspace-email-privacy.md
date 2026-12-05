---
title: Définir la confidentialité des e-mails
description: Propriétaires et administrateurs bloquent des adresses et domaines pour tous, ou protègent leurs échanges des autres membres, dans toutes les boîtes mail.
order: 6
updated: "2026-12-05"
related: [help/email-and-calendar/choose-who-sees-your-email, help/workspace/manage-members-and-roles, help/email-and-calendar/connect-your-google-account]
source: 354eb497b839
---

Les propriétaires et administrateurs listent des adresses et des domaines dans **Paramètres de l'espace de travail**, **E-mail et agenda**, **Visibilité des e-mails**. **Bloqué** masque leurs e-mails et réunions pour tout le monde, et **Protégé** masque seulement les conversations entre adresses protégées aux membres qui n'y ont pas participé.

:::who
{{ fact:roles.can.email.manage }}
:::

::::steps
1. Ouvrez **Paramètres de l'espace de travail**, puis **E-mail et agenda**, puis **Visibilité des e-mails**.
2. Cliquez sur **Ajouter des adresses**.
3. Saisissez des **Adresses e-mail**, ou des domaines sous **Domaines**, en appuyant sur Entrée après chacun.
4. Activez **Inclure les sous-domaines** pour couvrir aussi des adresses comme `user@mail.example.com` quand vous ajoutez `example.com`.
5. Cliquez sur **Soumettre**. Les nouvelles entrées ont le niveau **Protégé**. Pour en passer une en **Bloqué**, cliquez sur son niveau dans la ligne et choisissez **Bloqué**.
::::

![L'onglet Visibilité des e-mails, avec les onglets Boîtes mail, Visibilité des e-mails et Création d'enregistrements à gauche et les deux entrées système marquées comme protégées](/help-assets/email-and-calendar/set-workspace-email-privacy-1.png)

## Protégé ou Bloqué

- **Protégé** : masqué aux membres seulement quand tous les participants de l'e-mail, ou tous les participants de la réunion, sont protégés. Le propriétaire de la boîte mail le voit toujours, comme toute personne inscrite comme participant de la réunion. Une conversation qui inclut aussi quelqu'un de non protégé reste visible.
- **Bloqué** : masqué pour tout le monde, propriétaire de la boîte mail compris, quand cette adresse figure sur l'e-mail ou la réunion.

Une personne ou une entreprise dont l'adresse est protégée ou bloquée affiche « Rien à afficher ici » dans ses onglets **E-mails** et **Réunions**, même pour les conversations qui incluent d'autres personnes.

Les adresses de vos membres et leurs domaines professionnels sont protégés dès le départ. Ces lignes indiquent **Valeur système** et s'appliquent toujours. **Supprimer**, l'icône de corbeille d'une ligne, retire une entrée que vous avez ajoutée.

## Choisir les enregistrements que crée la synchronisation

Dans **Création d'enregistrements**, le choix sous **Création automatique d'enregistrements** définit ce qui se passe quand un e-mail ou une réunion synchronisés concernent quelqu'un qui n'est pas encore dans votre CRM :

| Mode | Ce qui est créé |
|---|---|
| **Toutes les personnes** | Une personne pour chaque personne qui apparaît dans les e-mails et réunions des membres |
| **Création sélective de personnes** | Une personne seulement pour quelqu'un à qui un membre a écrit, ou qui apparaît dans les réunions d'un membre |
| **Aucune** | Rien. Les e-mails et réunions restent liés aux enregistrements que vous créez vous-même |

**Création sélective de personnes** est marquée **Recommandé** et c'est le réglage d'un nouvel espace de travail. Elle garde les newsletters et les e-mails entrants non sollicités hors de votre CRM.

**Créer automatiquement les enregistrements d'entreprise** ajoute une entreprise à partir du domaine e-mail d'une nouvelle personne. Ce réglage est indisponible quand le mode est **Aucune**. Cliquez sur **Enregistrer** pour appliquer votre choix.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Domaines saisis | Une valeur qui n'est pas un domaine est ignorée, même si « Visibilité des e-mails mise à jour. » s'affiche. Vérifiez la liste après avoir soumis |
| Adresses saisies | Chacune doit être une adresse e-mail valide, sinon « Le champ adresses e-mail doit être une adresse e-mail valide. » empêche l'enregistrement |
| Enregistrements jamais créés | Les domaines e-mail de vos membres, les domaines de messagerie gratuite comme gmail.com pour les entreprises, et les expéditeurs automatiques comme les adresses no-reply |
| Un changement de mode | Ne s'applique qu'aux e-mails et réunions synchronisés ensuite. Les enregistrements déjà créés restent |
| Une seule boîte mail | Un membre masque des expéditeurs dans sa seule boîte mail avec sa **Liste de blocage de cette boîte mail**, voir [Choisir qui voit vos e-mails](/fr/help/email-and-calendar/choose-who-sees-your-email) |
