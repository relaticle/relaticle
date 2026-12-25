---
title: Créer une séquence
description: Ajoutez des étapes de relance, écrivez les e-mails, réglez les attentes et publiez. Partez de zéro ou d'une séquence prête, puis copiez-la ou archivez-la.
order: 1
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/sequences/share-a-sequence]
source: f05a77bf9cdd
---

Cliquez sur **Séquences** dans la barre latérale, puis sur **Nouvelle séquence**, ajoutez vos étapes et publiez-les. Rien ne commence tant que vous n'avez pas [inscrit un enregistrement](/fr/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Par exemple, une séquence vous rappelle d'envoyer un récapitulatif le jour d'une démo, d'appeler deux jours plus tard, puis de clore le suivi. Si la personne répond, la séquence s'arrête là.

## La créer et la publier

::::steps
1. Cliquez sur **Séquences** dans la barre latérale, puis sur **Nouvelle séquence**. Saisissez un **Nom**, par exemple « Relance après une démo ».
2. Cliquez sur **Ajouter une étape à la séquence** et choisissez une étape.
3. Donnez un titre à l'étape. Une étape d'e-mail a aussi un **Objet** et un **Message**.
4. Réglez l'attente avant chaque étape en jours calendaires ou en jours ouvrés. La ligne au-dessus de l'étape 1 indique quand elle commence, par exemple **tout de suite**.
5. Cliquez sur **Publier** en haut de la page.
6. Cliquez sur **Activer**. La séquence accepte maintenant de nouvelles inscriptions, et le bouton devient **Inscrire**.
::::

![Une séquence dans l'éditeur. L'étape 1 commence tout de suite et est un rappel d'e-mail avec un objet et un message, suivi d'une attente et d'une tâche pour appeler la personne](/help-assets/sequences/create-a-sequence-1.png)

Tant que vous n'avez aucune séquence, la page en propose aussi trois toutes prêtes : **Après une démo**, **Relance de devis** et **Client silencieux**. Cliquez sur l'une d'elles pour l'ouvrir comme brouillon, puis changez ce que vous voulez.

**Aperçu** montre les étapes sans les commandes de modification.

## Écrire un e-mail

Les boutons sous le message mettent le texte en forme et ajoutent des liens, des listes, une **Image** ou un **Fichier**.

Cliquez sur **Insérer une variable**, ou tapez deux accolades ouvrantes, pour ajouter une valeur comme le prénom de la personne. Relaticle la remplit pour chaque personne. Cliquez ensuite sur la variable dans le texte et saisissez un mot sous **Si vide, utiliser**, comme « à vous » quand le prénom manque. Sans ce mot, une valeur vide bloque l'étape.

Si votre espace de travail a des modèles d'e-mail, **Insérer un modèle** en copie un dans l'étape. Changer le modèle plus tard ne change pas l'étape.

Les e-mails suivants affichent **Même conversation** à la place d'un objet, parce qu'ils répondent au premier. Vous pouvez changer cela sous [Ce que contient chaque e-mail](/fr/help/sequences/let-steps-run-without-a-person#ce-que-contient-chaque-e-mail).

## Laisser l'IA écrire une partie de l'e-mail

L'IA peut écrire une phrase ou un paragraphe qui change pour chaque personne, par exemple une ligne sur ce que fait son entreprise.

::::steps
1. Cliquez à l'endroit du message où le texte doit aller, puis sur **IA** sous le message.
2. Sous **Que doit écrire l’IA ?**, saisissez une consigne, par exemple « Une phrase sur ce que fait son entreprise ».
3. Choisissez **Une phrase** ou **Un paragraphe**, puis cliquez sur **Insérer**. La consigne figure maintenant dans le message.
::::

Pour changer la consigne, cliquez dessus dans le message, modifiez-la et cliquez sur **Mettre à jour**.

Relaticle écrit le texte une seule fois pour chaque personne, dans les quelques minutes qui suivent l'échéance de l'étape. D'ici là, **Aperçu** et la fenêtre d'inscription montrent la consigne.

L'IA lit les noms et les champs de la personne, de son entreprise et de l'opportunité inscrite. Elle laisse de côté les champs d'e-mail, de téléphone et de texte enrichi, ainsi que les liens vers d'autres enregistrements. Elle ne lit ni les notes ni les e-mails. Si l'enregistrement n'en dit pas assez, l'étape est [bloquée](/fr/help/sequences/work-through-the-steps#quand-une-exécution-a-besoin-de-vous).

L'IA peut se tromper sur un fait. Une personne lit donc chaque texte avant l'envoi de l'e-mail. Vous pouvez en utiliser un dans un **Rappel d’e-mail** ou un **Brouillon à vérifier**. Une étape réglée sur **Envoyer automatiquement** ne peut pas être publiée avec un texte IA.

Sur Relaticle Cloud, chaque texte utilise [1 crédit IA](/fr/help/ai-assistant/ai-credits-and-limits#ce-que-coûte-un-texte-ia-dans-une-séquence) par personne.

## La modifier plus tard

Relaticle enregistre de lui-même chaque modification dans le brouillon. Les nouvelles inscriptions utilisent la version publiée jusqu'à ce que vous cliquiez de nouveau sur **Publier**.

Une étape inachevée, par exemple sans titre, bloque l'enregistrement de tout le brouillon. Le haut de la page indique alors **Non enregistré** et la raison. Terminez l'étape et tout s'enregistre.

Pour abandonner des modifications non publiées, cliquez sur le statut à côté d'**Aperçu**, puis sur **Annuler les modifications**. Le brouillon revient à la version publiée. Cette action est irréversible.

## Les étapes

| Étape | Ce qui se passe le jour prévu |
|---|---|
| **Rappel d’e-mail** | Une tâche pour envoyer l'e-mail que vous avez écrit. Relaticle ne l'envoie pas |
| **Tâche** | Une tâche pour une personne, comme un appel, un message LinkedIn ou un devis |
| **Note** | Relaticle ajoute une note à l'enregistrement |
| **Modification de l’enregistrement** | Relaticle renseigne ou vide des champs de l'enregistrement |

Une étape d'e-mail peut faire plus qu'un rappel. Sous **À l’échéance**, choisissez **Brouillon à vérifier** ou **Envoyer automatiquement**. Ces deux choix, ainsi que les étapes **Note** et **Modification de l’enregistrement**, attendent qu'un propriétaire ou un administrateur les active. Voir [Laisser des étapes se faire sans personne](/fr/help/sequences/let-steps-run-without-a-person).

Une tâche va au **Responsable de l’inscription**, sauf si l'étape désigne un autre membre. **En cas de retard** décide de ce qui se passe quand personne ne répond à temps à une étape :

- **La fermer à l’étape suivante** est le choix par défaut. L'étape se ferme quand la suivante arrive à échéance. La dernière étape se ferme {{ fact:sequences.listen_days }} jours après sa date. Avant une **Note**, une **Modification de l’enregistrement** ou un e-mail réglé sur **Envoyer automatiquement**, le choix devient **Attendre qu’elle soit terminée**, et l'étape reste ouverte jusqu'à ce que vous y répondiez.
- **Me demander** garde l'étape ouverte jusqu'à ce que vous y répondiez ou la passiez.
- **Obligatoire** la garde ouverte, et on ne peut pas la passer.

## Modifier une séquence avec Rela

Ouvrez une séquence, cliquez sur **Demander à Rela** et dites quoi changer, comme « raccourcis le premier e-mail » ou « attends trois jours ouvrés avant l'appel ». Rela, l'assistant IA intégré, sait quelle séquence est ouverte et montre la modification sur une carte, avec l'ancien texte et le nouveau.

Cliquez sur **Enregistrer** sur la carte. La page ouverte se met à jour seule et marque chaque étape changée avec **Modifiée à l’instant**.

Relaticle enregistre ce que vous avez écrit avant d'envoyer votre message. Si vous modifiez la séquence pendant que la carte attend, la carte n'est plus à jour et ne peut pas être enregistrée. Demandez de nouveau à Rela.

## Trouver, copier ou retirer une séquence

Dans **Séquences**, utilisez **Trier**, **Grouper** et les filtres pour en trouver une. Cliquez sur son étoile pour la garder dans la barre latérale. Le menu de chaque séquence contient le reste :

- **Nom et description** change les deux.
- **Dupliquer** crée un brouillon avec les mêmes étapes et les mêmes réglages. La copie est désactivée, sans personne dedans, sans activation et sans boîte mail autorisée.
- **Archiver** désactive la séquence et la retire de la liste. S'il y reste des personnes, vous choisissez si elles s'arrêtent ou continuent. Pour la récupérer, réglez **Statut** sur **Archivée** et cliquez sur **Restaurer**. Elle reste désactivée jusqu'à ce que vous cliquiez sur **Activer**.
- **Supprimer** n'apparaît que pour une séquence jamais publiée. Cette action est irréversible.

Pour ne plus accepter de nouvelles personnes sans archiver, cliquez sur le statut à côté d'**Aperçu** et désactivez **Nouvelles inscriptions**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Étapes | Jusqu'à {{ fact:sequences.max_steps }} dans une séquence |
| Attente | De 0 à {{ fact:sequences.max_wait_days }} jours avant une étape |
| Jours ouvrés | Excluent le samedi et le dimanche. Les jours fériés comptent comme des jours ouvrés |
| Jours et horaires actifs | Au départ, du lundi au vendredi, de 09:00 à 17:00 dans votre fuseau horaire. Changez-les dans **Paramètres**, sous **Calendrier** |
| Fichiers | Jusqu'à {{ fact:sequences.max_files }} dans un e-mail, chacun jusqu'à {{ fact:email.max_attachment_size }} et tous ensemble jusqu'à {{ fact:email.max_attachments_total }}. Une boîte mail Microsoft [en permet moins](/fr/help/email-and-calendar/connect-your-microsoft-account#limites-et-ce-qui-nest-pas-possible) |
| Textes IA | Jusqu'à {{ fact:sequences.max_prompts }} dans un e-mail, jamais dans l'objet. Une installation auto-hébergée demande une [clé pour Claude ou GPT, ou un modèle dans Ollama](/fr/developers/self-hosting#variables-denvironnement) |
| Images | JPG, PNG, GIF ou WebP |
| Rela | Écrit le texte d'un e-mail et ne peut pas ajouter de fichiers ni d'images |
| Offre | Sur Relaticle Cloud, une offre payante. L'[essai](/fr/help/workspace/billing-and-plans) ne comprend pas les séquences |
| Quand l'offre prend fin | Rien de nouveau ne commence et rien n'est envoyé. Vous pouvez toujours lire vos séquences et arrêter les personnes qui s'y trouvent |
| Rôles | Les lecteurs peuvent lire une séquence, mais ne peuvent ni la modifier ni inscrire personne |
