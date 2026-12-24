---
title: Avancer dans les étapes
description: Voyez qui en est à quelle étape, notez appels et e-mails, mettez en pause ou arrêtez un parcours, et voyez pourquoi une séquence a pris fin.
order: 3
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/tasks-and-notes/work-with-tasks]
source: ba7490804718
---

Ouvrez la séquence, cliquez sur **Destinataires** et choisissez une personne. Vous voyez l'étape en cours, celles qui restent et ce qui s'est déjà passé.

:::who
{{ fact:roles.can.records.create }}
:::

![L'onglet Destinataires d'une séquence. L'étape en cours d'une personne est un rappel d'appel, avec les boutons Personne jointe et Sans réponse, au-dessus de la liste des étapes](/help-assets/sequences/work-through-the-steps-1.png)

## Noter le résultat

- Pour un e-mail, envoyez-le depuis votre boîte mail et cliquez sur **Enregistrer l’e-mail envoyé**.
- Pour un appel, cliquez sur **Sans réponse** pour passer à l'étape suivante, ou sur **Personne jointe** pour terminer le parcours.
- Pour une tâche, cliquez sur **Terminer la tâche**.

Indiquez quand vous l'avez fait sous **Heure réelle de la tentative** et cliquez sur **Confirmer**. L'attente suivante part de ce moment.

Vous pouvez aussi marquer la tâche comme terminée dans **Tâches**. Cela termine une étape **Tâche interne**. Pour un e-mail ou un appel, la séquence demande toujours le résultat.

## Changer un seul parcours

**Mettre en pause**, **Reprendre**, **Arrêter**, **Réattribuer** et **Passer l’étape** agissent sur le parcours d'une seule personne. Une pause ou un arrêt demande un motif.

## Quand un parcours a besoin de vous

Un parcours attend son responsable quand un e-mail doit être approuvé, qu'une étape a échoué ou qu'un message est peut-être une réponse. Le responsable reçoit une notification dans la **Boîte de réception**, et **Vérifier** ouvre le parcours. Le filtre **Décision requise** sous **Destinataires** liste tous les parcours en attente.

## Quand un parcours se termine seul

Un parcours se termine après sa dernière étape, ou plus tôt quand il n'y a plus rien à relancer. Ouvrez **Paramètres** et regardez sous **Sorties**.

- **Le destinataire répond** est toujours actif. Une réponse du destinataire termine le parcours. Une réponse d'une autre personne de la conversation ne le termine pas.
- **Réunion planifiée** termine le parcours quand une nouvelle réunion avec la personne est confirmée dans l'agenda du responsable.
- **Étape de l’opportunité** le termine quand l'opportunité atteint une étape que vous choisissez. Une étape que la séquence a elle-même définie ne termine pas son propre parcours.

Relaticle connaît les e-mails qu'il a envoyés pour vous. Quand vous en envoyez un depuis votre propre boîte mail, ouvrez le parcours et utilisez **Lier un e-mail envoyé**, pour qu'une réponse compte.

Les réponses et les réunions demandent une boîte mail [Google](/fr/help/email-and-calendar/connect-your-google-account) ou [Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account) connectée. Si Relaticle n'est pas sûr qu'une réponse appartienne au parcours, comme un message d'absence, il le met en pause et demande au responsable.
