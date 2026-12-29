---
title: Interroger Rela sur les données de votre CRM
description: Posez vos questions à Rela avec vos propres mots sur vos entreprises, personnes, opportunités, tâches et notes. Chaque réponse lie les enregistrements cités.
order: 1
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 55d70edaf943
---

Rela, l'assistant IA intégré, répond en langage courant aux questions sur vos entreprises, personnes, opportunités, tâches et notes, et met un lien vers chaque enregistrement qu'il cite. Écrivez dans **Posez votre question...** sur l'accueil ou cliquez sur **Demander à Rela** en haut, avec jusqu'à 5 000 caractères et un fichier de {{ fact:chat.max_attachment_size }} maximum par message.

::::steps
1. Ouvrez **Accueil** et écrivez dans **Posez votre question...**, ou cliquez sur **Demander à Rela** dans la barre du haut pour ouvrir le chat par-dessus la page où vous êtes.
2. Posez votre question avec vos propres mots, par exemple quelles opportunités se concluent ce mois-ci.
3. Pour partager un fichier, cliquez sur **Joindre un fichier CSV, TXT ou MD**.
4. Envoyez le message. Rela répond dans le chat et met un lien vers chaque enregistrement mentionné.
::::

![La zone de message sur Accueil avec une question sur les opportunités qui se concluent ce mois-ci, prête à envoyer, au-dessus du bouton de pièce jointe, du sélecteur de modèle sur Auto et du bouton d'envoi](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

Tapez **@** pour mentionner un enregistrement. Les entreprises, personnes, opportunités, tâches et notes apparaissent pendant la saisie, et Rela lit celui que vous choisissez.

## Ce à quoi Rela peut répondre

- **Trouver des enregistrements.** Rela cherche comme vous et met un lien vers chaque enregistrement cité.
- **Résumés.** La synthèse d'une entreprise et de tout ce qui lui est rattaché, ou une vue d'ensemble de l'espace de travail.
- **Chiffres du pipeline.** Nombres et totaux par étape ou par entreprise, tirés directement de vos opportunités.
- **Membres.** Qui fait partie de l'espace de travail, pour assigner le travail.
- **Fichiers.** Les lignes d'un CSV deviennent des enregistrements proposés, {{ fact:chat.attachment_rows }} par réponse. Pour le reste d'un fichier de personnes ou d'entreprises, Rela donne un lien vers l'assistant d'importation.

Quand vous ouvrez le chat depuis la page d'un enregistrement, une pastille au-dessus de la zone de message nomme cet enregistrement et Rela le prend comme contexte. Fermez la pastille pour l'écarter.

## Gérer vos conversations

Chaque chat est enregistré et reçoit un titre tiré du premier échange. Dans le groupe **Chats** de la barre latérale, le menu d'une ligne propose **Renommer le chat** et **Supprimer le chat**, et **Tous les chats** ouvre une liste avec recherche. Cliquez sur **Nouveau chat** ou appuyez sur `n` pour en commencer un autre.

Sous chaque réponse, vous pouvez la copier, la régénérer ou la noter d'un pouce levé ou baissé. Survolez un message envoyé et cliquez sur **Modifier le message** pour le changer : la conversation reprend à partir de là.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Longueur d'un message | 5 000 caractères |
| Fichiers | Un fichier CSV, TXT ou MD par message, jusqu'à {{ fact:chat.max_attachment_size }} |
| Texte d'un fichier TXT ou MD | Rela lit les premiers {{ fact:chat.text_file_limit }} de chaque fichier. Un chat contient au plus {{ fact:chat.conversation_text_limit }} de texte joint, ensuite ouvrez un nouveau chat pour en joindre davantage |
| Lignes proposées depuis un CSV | {{ fact:chat.attachment_rows }} par réponse, avec un lien vers l'assistant d'importation pour le reste d'un fichier de personnes ou d'entreprises |
| Durée d'une réponse | Une réponse s'arrête après {{ fact:chat.reply_timeout }} secondes et l'indique. Demandez une réponse plus courte ou en plusieurs parties. Les modifications déjà proposées restent sur leur carte |
| Rythme d'envoi | L'espace de travail partage une limite par minute. Au-delà, le chat affiche **Envoi trop rapide** avec un compte à rebours et envoie votre message tout seul |
| Modifications | Chaque création, mise à jour ou suppression attend votre approbation, comme l'explique [Approuver les modifications proposées par Rela](/fr/help/ai-assistant/approve-what-the-assistant-changes) |
| Exports | Rela ne peut pas exporter d'enregistrements vers un fichier. Rela met un lien vers la page qui le fait |
