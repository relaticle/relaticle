---
title: Avancer dans les étapes
description: Voyez qui en est à quelle étape, notez le résultat, répondez à une question, et mettez en pause, réattribuez ou arrêtez une ou plusieurs personnes.
order: 3
updated: "2026-12-27"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/see-the-results-of-a-sequence, help/tasks-and-notes/work-with-tasks]
source: 324f371e6407
---

Ouvrez la séquence, cliquez sur **Destinataires** et choisissez une personne. Vous voyez l'étape en cours, celles qui restent et ce qui s'est déjà passé.

:::who
{{ fact:roles.can.records.create }}
:::

![L'onglet Destinataires d'une séquence. L'étape en cours d'une personne est une tâche pour l'appeler, avec les boutons Terminé et Contact établi, au-dessus de la liste des étapes](/help-assets/sequences/work-through-the-steps-1.png)

## Noter le résultat

- Pour un e-mail, envoyez-le depuis votre boîte mail connectée. Relaticle le trouve et ferme l'étape pour vous.
- Pour une tâche, comme un appel ou un devis, cliquez sur **Terminé**.
- Quand vous avez joint la personne, par n'importe quel moyen, cliquez sur **Contact établi**. Cela termine l'exécution, quelle que soit son étape.

Si vous l'avez envoyé depuis une boîte mail qui n'est pas connectée, cliquez sur **Enregistrer l’e-mail envoyé**.

Quand vous cliquez sur l'un de ces boutons, indiquez quand vous l'avez fait sous **Date et heure réelles** et confirmez. L'attente suivante part de ce moment.

Vous pouvez aussi marquer la tâche comme terminée dans **Tâches**. Cela note l'étape pour vous. Quand une étape se termine sans être faite, sa tâche quitte votre liste de tâches et reste dans l'historique de l'exécution.

## Changer l'exécution d'une personne

**Mettre en pause** et **Reprendre** se trouvent à côté de l'étape en cours. Un bouton qui ne tient pas sur la ligne passe sous **Plus d’actions**. **Passer l’étape**, **Réattribuer**, **Enregistrer le désabonnement** et **Arrêter** sont sous **Plus d’actions**. Tant qu'un e-mail attend l'approbation ou qu'une étape est retenue, **Passer l’étape** est aussi un bouton. Une pause ou un arrêt demande un motif.

## En changer plusieurs à la fois

Cliquez sur l'icône **Sélectionner des personnes** au-dessus de la liste et cochez les personnes, ou cochez toutes celles de la liste. Réglez d'abord un filtre pour agir sur un groupe, comme les personnes d'un même responsable. Cliquez ensuite sur **Mettre en pause**, **Reprendre** ou **Arrêter**.

**Reprendre** peut attendre un jour que vous choisissez sous **Continuer le**.

## Répondre à une question sur une réponse

Une réponse dans la même conversation termine l'exécution toute seule. Quand Relaticle n'est pas sûr, il met l'exécution en pause et demande à son responsable. Par exemple, Maya écrit un nouvel e-mail au lieu de répondre, et Relaticle demande « Est-ce au sujet de la séquence ? »

- **Oui. Terminer l’exécution** le compte comme une réponse. Seul le responsable de l'exécution peut dire oui.
- **Non. Continuer** reprend à l'étape où l'exécution s'était arrêtée.

Si personne ne répond à cette question sous {{ fact:sequences.listen_days }} jours, l'exécution se termine.

Une réponse automatique comme « I'm out of office until 12 January » met l'exécution en pause jusqu'au lendemain de cette date. Relaticle ne lit la date que dans les réponses en anglais. Pour les autres langues, il vous pose la question.

## Quand une exécution a besoin de vous

Une exécution attend aussi son responsable quand un e-mail doit être approuvé ou qu'une étape a échoué. Le responsable reçoit une notification dans la **Boîte de réception**, et **Vérifier** ouvre l'exécution. La notification disparaît dès que plus rien n'attend de décision. Le filtre **Décision requise** sous **Destinataires** liste toutes les exécutions en attente.

Si l'IA n'a pas pu écrire [sa partie d'un e-mail](/fr/help/sequences/create-a-sequence#laisser-lia-écrire-une-partie-de-le-mail), l'étape est bloquée et rien n'est envoyé. Ajoutez ce qui manque à l'enregistrement, ou attendez de nouveaux crédits IA s'ils sont épuisés. Si le service d'IA lui-même est en panne, Relaticle essaie trois fois en quelques minutes avant de bloquer l'étape. Ensuite, le responsable clique sur **Vérifier de nouveau**. **Passer l’étape** continue sans l'e-mail, sauf si l'étape est **Obligatoire**.

## Quand une exécution se termine d'elle-même

Une exécution se termine après sa dernière étape, ou plus tôt quand il n'y a plus rien à relancer. Ouvrez **Paramètres** et regardez sous **Sorties**.

- **Le destinataire répond** est toujours actif. Une réponse du destinataire termine l'exécution. Une réponse d'une autre personne de la conversation ne la termine pas.
- **Réunion planifiée** termine l'exécution quand une nouvelle réunion avec la personne est confirmée dans l'agenda du responsable.
- **Étape de l’opportunité** la termine quand l'opportunité atteint une étape que vous choisissez. Une étape que la séquence a elle-même définie ne termine pas sa propre exécution.

Une réponse qui arrive jusqu'à {{ fact:sequences.listen_days }} jours après la dernière étape compte encore. Le responsable reçoit une notification dans la **Boîte de réception** pour chaque réponse.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Réponses, réunions et e-mails envoyés | Demandent une boîte mail [Google](/fr/help/email-and-calendar/connect-your-google-account) ou [Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account) connectée. Seuls comptent les e-mails plus récents que la connexion |
| E-mail envoyé | Ferme l'étape à faire quand il part vers l'adresse de l'exécution, depuis la boîte mail du responsable de l'exécution ou de la personne qui a la tâche. Relaticle ne vérifie pas le texte. Tout e-mail vers cette adresse compte donc |
| Deux séquences pour une adresse | Relaticle lie l'e-mail envoyé aux deux et ne ferme aucune étape. Cliquez sur **Enregistrer l’e-mail envoyé** dans la bonne |
