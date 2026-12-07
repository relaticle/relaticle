---
title: Capturer des prospects depuis un formulaire
description: Relaticle n'a pas de générateur de formulaires. Maxforms se connecte à Relaticle Cloud et crée à chaque envoi les enregistrements liés que vous choisissez.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, docs/rest-api/overview, help/ai-assistant/connect-claude-or-chatgpt]
source: 3dcf8b068089
---

Maxforms, un générateur de formulaires, se connecte à Relaticle Cloud et transforme chaque envoi en enregistrements liés que vous activez par formulaire : une entreprise, une personne, une opportunité, une note et une tâche. Connectez-le depuis l'onglet **Integrate** du formulaire dans Maxforms, puis approuvez-le une fois dans Relaticle avec **Autoriser**.

:::who
{{ fact:roles.can.records.create }} Maxforms écrit au nom de la personne qui l'a connecté.
:::

::::steps
1. Dans Maxforms, ouvrez l'onglet **Integrate** du formulaire, trouvez la carte **Relaticle** et cliquez sur **Connect**.
2. Cliquez sur **Connect New Account** et connectez-vous à Relaticle si on vous le demande.
3. Sur l'écran de Relaticle, choisissez l'espace de travail sous **Quel espace de travail ?** si vous appartenez à plusieurs espaces de travail, puis cliquez sur **Autoriser**.
4. De retour dans Maxforms, sous **What each submission creates**, activez les enregistrements voulus, comme **Create Company**, et associez chaque attribut Relaticle à une réponse du formulaire. Vos attributs personnalisés figurent à côté des attributs intégrés.
5. Enregistrez, envoyez un test et ouvrez les nouveaux enregistrements dans Relaticle.
::::

Maxforms affiche ses libellés en anglais.

## Ce que crée un envoi

| Enregistrement | Ce qu'il contient en général |
|---|---|
| Entreprise | L'organisation de la personne qui remplit le formulaire |
| Personne | La personne qui remplit le formulaire, liée à l'entreprise |
| Opportunité | Ce que le formulaire ouvre, liée à l'entreprise et à la personne |
| Note | Les réponses, rattachées aux enregistrements ci-dessus |
| Tâche | Un suivi, rattaché de la même façon |

Un formulaire qui n'a besoin que d'une personne et d'une note ne crée que ces deux enregistrements.

## Éviter les personnes et entreprises en double

Maxforms peut retrouver une personne ou une entreprise que vous avez déjà au lieu d'en ajouter une deuxième. Les personnes correspondent par **E-mails** et les entreprises par **Domaines**, car deux enregistrements ne partagent jamais un e-mail ou un domaine.

Dans les réglages Relaticle du formulaire dans Maxforms, associez la réponse e-mail à **E-mails**, puis choisissez **E-mails** sous **Match existing people by**. Faites de même avec **Domaines** pour les entreprises. Un nouvel envoi de la même personne met alors à jour sa personne et son entreprise. L'opportunité, la note et la tâche sont ajoutées à chaque fois.

## Voir ou révoquer la connexion

Ouvrez **Jetons d'accès** depuis le menu de votre avatar. Maxforms figure sous **Connecteurs IA** avec l'espace de travail dans lequel il écrit. **Révoquer** coupe son accès immédiatement pour chaque formulaire connecté, et les nouveaux envois n'arrivent plus tant que vous ne le reconnectez pas.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Générateur de formulaires | Relaticle n'a pas son propre générateur de formulaires. Le formulaire se trouve dans [Maxforms](https://maxforms.com/integrations/relaticle) |
| Relaticle Cloud uniquement | Maxforms ne peut pas se connecter à une installation auto-hébergée. Une installation auto-hébergée peut recevoir les données d'un formulaire par l'[API REST](/fr/developers/rest-api#upsert-dune-personne-ou-dune-entreprise), dont les endpoints d'upsert mettent à jour une personne ou une entreprise par un attribut unique |
| Autorisations | Maxforms demande à lire vos enregistrements, et à les créer et les mettre à jour. Il ne peut rien supprimer |
| Un espace de travail | Chaque connexion écrit dans l'unique espace de travail choisi avec **Autoriser** |
| Espaces de travail en pause | Un espace de travail en pause ne peut pas être choisi. Les envois vers un espace de travail mis en pause plus tard échouent jusqu'à ce qu'il soit de nouveau abonné |
| Mises à jour | Seules les personnes et les entreprises sont mises à jour. Les opportunités, les notes et les tâches sont ajoutées à chaque envoi |
