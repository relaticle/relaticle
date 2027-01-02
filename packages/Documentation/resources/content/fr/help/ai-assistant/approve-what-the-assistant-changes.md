---
title: Approuver les modifications proposées par Rela
description: Rela prépare chaque modification sous forme de carte, et rien n'est enregistré avant votre approbation. Modifiez ou excluez une valeur avant.
order: 2
updated: "2026-12-25"
related: [help/ai-assistant/ask-questions-about-your-data, help/getting-started/use-custom-attributes, help/email-and-calendar/use-your-email-with-an-ai-assistant]
source: b34da8bb0a4d
---

Rela, l'assistant IA intégré, n'écrit jamais seul dans votre CRM : chaque création, mise à jour ou suppression qu'il prépare attend sur une carte à la place de la zone de message. Rien n'est enregistré avant que vous cliquiez sur **Approuver**, et d'ici là vous pouvez modifier une valeur ou l'exclure.

:::who
{{ fact:roles.can.records.update }} L'approbation exécute la modification en votre nom, avec les permissions de votre rôle.
:::

::::steps
1. Demandez une modification à Rela, par exemple « crée une tâche de suivi pour Acme » ou « passe cette opportunité en Negotiation ».
2. Lisez la carte. Elle liste chaque enregistrement avec toutes les valeurs qu'elle définit, et une mise à jour affiche l'ancienne valeur barrée à côté de la nouvelle.
3. Pour corriger une valeur, cliquez sur le crayon à côté, changez-la et cliquez sur **Enregistrer**.
4. Pour exclure un élément, survolez un champ, une ligne ou un enregistrement et cliquez sur sa **×**. Il reste sur la carte, barré, et **Conserver** le rétablit.
5. Cliquez sur **Approuver** ou appuyez sur `⌘↵`. Cliquez sur **Abandonner** pour ne rien écrire.
::::

![Une carte de proposition pour créer la tâche Send updated proposal to Figma, listant son titre, l'entreprise et l'opportunité liées, la personne assignée, le statut, l'échéance et la priorité, avec les boutons Abandonner et Approuver](/help-assets/ai-assistant/approve-what-the-assistant-changes-1.png)

Le bouton compte ce qu'il écrit, par exemple **Approuver 3 modifications**, et une suppression affiche **Supprimer 2 tâches** en rouge. Rela peut définir tout champ que vous pourriez définir dans le formulaire de l'enregistrement, y compris les attributs personnalisés de votre espace de travail, et chacun de ces changements apparaît sur la carte.

## Lots et plans

« Ajoute ces cinq personnes de mes notes de réunion » arrive sous forme d'une seule carte qui liste les cinq. Excluez celles que vous ne voulez pas et approuvez le reste. Les suppressions fonctionnent de la même façon.

Une demande qui nécessite plusieurs modifications liées, comme une nouvelle entreprise avec une personne et une tâche rattachées, arrive sous forme d'un seul plan que vous approuvez une fois. Un enregistrement que le plan crée et auquel une autre étape renvoie est marqué **nouveau**. Si vous excluez cet enregistrement, les étapes qui y renvoient sont exclues avec lui : la carte les nomme, avec **Conserver** pour les rétablir.

## Quand quelqu'un a modifié l'enregistrement entre-temps

Si quelqu'un modifie un champ après que Rela a proposé de le changer, la carte indique qui l'a changé, pour quelle valeur et quand. L'approbation demande alors un clic, jamais le clavier, et pour une mise à jour unique le bouton affiche **Écraser**. Excluez ce champ pour garder la valeur de l'autre personne (dans un lot ou un plan, excluez cet enregistrement), ou abandonnez la proposition. Une modification d'un champ que la proposition ne touche pas ne change rien.

Si la modification arrive pendant que la carte est ouverte, votre premier clic affiche le changement au lieu d'approuver. Cliquez à nouveau une fois que vous l'avez lu.

## E-mails et invitations

Un e-mail s'approuve à part. Sa carte affiche tous les destinataires et le message entier, et son bouton affiche **Envoyer l'e-mail**. Un plan le présente comme « Ensuite, envoyer l'e-mail » et ne l'envoie jamais avec les autres étapes : une fois le plan approuvé, l'e-mail a la carte pour lui seul. Voir [Utiliser vos e-mails avec un assistant IA](/fr/help/email-and-calendar/use-your-email-with-an-ai-assistant).

Inviter quelqu'un dans votre espace de travail lui envoie aussi un e-mail, c'est pourquoi une invitation garde son propre bouton **Envoyer l'invitation**.

Inscrire des personnes à une [séquence](/fr/help/sequences/enroll-people-in-a-sequence) qui envoie des e-mails d'elle-même s'approuve aussi à part.

## Après votre décision

La carte disparaît et la conversation garde un reçu, par exemple **3 modifications appliquées**, avec une ligne par enregistrement qui renvoie vers lui. Ce que vous avez exclu apparaît barré. Une proposition abandonnée laisse une ligne grise, et la plus récente propose **Proposer à nouveau**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Enregistrements sur une carte | {{ fact:chat.max_batch_size }} |
| Étapes liées dans un plan | {{ fact:chat.max_plan_steps }} |
| Durée d'attente d'une carte | {{ fact:chat.proposal_expiry_hours }} heures, ou {{ fact:chat.setup_proposal_expiry_days }} jours dans le chat de configuration de l'espace de travail. Ensuite sa ligne affiche **expiré**, et **Proposer à nouveau** crée une nouvelle carte |
| Approbation au clavier | Pas pour les suppressions, e-mails, invitations ou écrasements, qui demandent un clic |
| Discuter pendant qu'une carte attend | La carte prend la place de la zone de message, alors approuvez-la ou abandonnez-la d'abord. Vous ne pouvez pas régénérer une réponse dont la carte est en attente |
| Enregistrements liés | Supprimer un enregistrement ne supprime jamais les enregistrements qui lui sont liés |
| Définitions d'attributs personnalisés | Les créer et les modifier depuis le chat suit la page **Attributs personnalisés**. {{ fact:roles.can.fields.manage }} |
