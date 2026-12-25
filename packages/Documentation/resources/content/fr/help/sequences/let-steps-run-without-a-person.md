---
title: Laisser des étapes se faire sans personne
description: Une séquence peut envoyer d'elle-même des e-mails, ajouter des notes ou changer des champs. Un propriétaire ou administrateur autorise d'abord chaque version.
order: 4
updated: "2026-12-25"
related: [help/sequences/create-a-sequence, help/sequences/enroll-people-in-a-sequence, help/email-and-calendar/connect-your-google-account]
source: 2a0c6f148e8a
---

Publiez la séquence, activez-la, puis ouvrez ses **Paramètres** et cliquez sur **Activer la version 1** sous **Travail sans personne**. D'ici là, ces étapes sont retenues et rien n'est envoyé.

:::who
{{ fact:roles.can.members.manage }} Les membres peuvent préparer les étapes, et chaque personne autorise sa propre boîte mail.
:::

## Ce qui demande une activation

| Étape | Ce qu'elle fait une fois active |
|---|---|
| **Note** | Ajoute une note à l'enregistrement inscrit |
| **Modification de l’enregistrement** | Renseigne ou vide des champs d'une entreprise, d'une personne ou d'une opportunité |
| E-mail réglé sur **Brouillon à vérifier** | Prépare l'e-mail, puis attend que son expéditeur approuve ce message exact |
| E-mail réglé sur **Envoyer automatiquement** | Envoie l'e-mail sans autre clic. Il ne peut pas contenir de [texte IA](/fr/help/sequences/create-a-sequence#laisser-lia-écrire-une-partie-de-le-mail) |

Vous le choisissez pour chaque étape d'e-mail dans l'éditeur, sous **À l’échéance**. Chaque étape d'e-mail est d'abord réglée sur **Prévenir une personne**.

## Activer une version

::::steps
1. Cliquez sur **Publier**, puis sur **Activer**.
2. Ouvrez **Paramètres** et lisez **Travail sans personne**. Chaque étape y figure, avec son délai, son texte et qui peut être inscrit.
3. En tant que propriétaire ou administrateur, cliquez sur **Activer la version 1**. Le numéro est celui de la version publiée.
4. Si la séquence envoie des e-mails, chaque personne dont elle utilise la boîte mail clique sur **Autoriser ma boîte** sous **Boîtes mail d’envoi**.
::::

Mettez la séquence en marche avec **Activer** avant d'activer la version. L'activation d'une version ne couvre que ce qui a été vérifié. Si la séquence était désactivée, il faut une deuxième activation après sa mise en marche. C'est aussi le cas quand quelqu'un connecte plus tard une boîte mail à l'espace de travail.

Entre-temps, les tâches de rappel continuent normalement. Une nouvelle version demande sa propre activation, car ses étapes ont pu changer.

Pour retirer l'activation, cliquez sur **Révoquer** : ces étapes s'arrêtent pour tous les enregistrements de cette version.

## Autoriser une boîte mail

Un e-mail part de la boîte mail choisie sous **Envoyer depuis** lors de l'inscription de la personne. Le titulaire de cette boîte mail l'autorise, pour cette séquence seulement.

Un collègue peut demander votre boîte mail. La question attend dans votre **Boîte de réception**, sous **Demandes**. Si vous cliquez sur **Autoriser**, vous êtes responsable des personnes inscrites depuis votre boîte mail, avec leurs réponses, leurs brouillons et leurs tâches.

Pour revenir en arrière, cliquez sur **Ne plus autoriser** dans **Paramètres**. Si vous ne pouvez pas modifier la séquence, vous trouvez **Ne plus autoriser** sur la page **Séquences**. Un propriétaire ou un administrateur peut aussi y mettre fin.

## Ce que contient chaque e-mail

Ouvrez **Paramètres** et regardez sous **E-mails**. Cliquez sur **Publier** après une modification.

| Réglage | Ce qu'il fait |
|---|---|
| **Une seule conversation** | Actif au départ. Chaque e-mail suivant répond au précédent, avec « Re: » et le premier objet. Désactivez-le pour donner à chaque e-mail son propre objet |
| **Signature** | Actif au départ. Ajoute la [signature](/fr/help/email-and-calendar/read-and-reply-to-email#ajouter-une-signature) par défaut de la boîte mail qui envoie |
| **Lien de désinscription** | Quatre textes au choix, comme « Se désabonner » ou « Vous n’êtes pas la bonne personne ? Se désabonner ». Le lien lui-même reste toujours |

La loi américaine demande une adresse postale dans les e-mails commerciaux. Pour ajouter la vôtre, un propriétaire ou un administrateur ouvre **Paramètres de l'espace de travail**, **Général**, saisit l'**Adresse postale** sous **Séquences** et clique sur **Enregistrer**. Elle figure ensuite sous le lien de désinscription de chaque e-mail qu'une séquence envoie.

La signature, le lien et l'adresse ne figurent que dans les e-mails envoyés par Relaticle. Quand une étape vous rappelle d'envoyer l'e-mail, vous ajoutez votre propre signature.

## Quand les e-mails partent

Les e-mails partent pendant les jours et horaires actifs définis dans les **Paramètres**, à au moins {{ fact:sequences.gap_minutes }} minutes d'intervalle pour chaque boîte mail. Les relances partent avant les premiers e-mails. Une longue liste peut donc prendre des jours, et la [fenêtre d'inscription](/fr/help/sequences/enroll-people-in-a-sequence#démarrer-une-longue-liste) indique le jour où part le premier e-mail à la dernière personne.

Une boîte mail envoie jusqu'à {{ fact:sequences.daily_limit }} e-mails de séquence par jour. Si vous avez saisi votre propre [limite d'envoi](/fr/help/email-and-calendar/connect-your-google-account#gérer-une-boîte-mail-connectée) pour la boîte mail, les séquences en utilisent au plus les trois quarts. Vous pouvez ainsi encore écrire vous-même à vos interlocuteurs.

Pour une étape **Brouillon à vérifier**, l'expéditeur ouvre **Destinataires**, lit le message et choisit l'un des trois boutons :

- **Approuver et mettre en file d’attente** l'envoie au prochain moment libre.
- **Modifier** change l'objet et le texte pour cette seule personne. La séquence et les autres personnes gardent leur texte. La signature et le lien de désinscription restent, et un e-mail qui répond à un e-mail précédent garde son objet.
- **Passer l’étape** n'envoie rien et continue avec l'étape suivante. Une étape **Obligatoire** ne peut pas être passée.

Une étape est retenue, avec le motif affiché, quand une vérification échoue. C'est le cas d'une boîte mail déconnectée, d'une valeur manquante ou d'une adresse désabonnée. Corrigez la cause, puis le responsable clique sur **Vérifier de nouveau**. L'e-mail ne passe jamais à une autre boîte mail.

Si votre fournisseur de messagerie ne confirme pas un e-mail, Relaticle ne le renvoie jamais de lui-même. Regardez dans votre dossier **Envoyés**, puis marquez-le comme envoyé ou envoyez-le de nouveau.

## Adresses supprimées des envois

Aucune séquence de l'espace de travail n'écrit à une adresse supprimée des envois. Un rappel pour elle devient toujours une tâche, avec un avis.

| Motif | Peut-on lever la suppression ? |
|---|---|
| La personne a cliqué sur le lien de désinscription | Non |
| Vous avez choisi **Enregistrer le désabonnement** dans le menu **Plus d’actions** d'une exécution | Oui, par un propriétaire ou un administrateur |
| Un e-mail envoyé à la personne a été rejeté définitivement | Oui, par un propriétaire ou un administrateur |

Dans **Séquences**, cliquez sur **Adresses supprimées des envois** pour voir la liste, ajouter une adresse ou en **Lever** une.

## Quand une valeur a changé entre-temps

Une étape **Modification de l’enregistrement** n'écrase jamais une valeur que quelqu'un a modifiée après le début de l'exécution. Elle montre la valeur à l'inscription, la valeur actuelle et celle qu'elle appliquerait. Le responsable de l'inscription clique sur **Appliquer la modification** ou passe l'étape.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| E-mail | Demande une boîte mail [Google](/fr/help/email-and-calendar/connect-your-google-account) ou [Microsoft](/fr/help/email-and-calendar/connect-your-microsoft-account) connectée et capable d'envoyer |
| Une limite d'envoi de 1 | Ne laisse aucun e-mail pour les séquences. Réglez les limites par heure et par jour de la boîte mail sur 2 ou plus |
| Boîte mail Microsoft | Un e-mail suivant peut attendre jusqu'à un jour qu'Outlook rattache le précédent. Ensuite, il part comme un nouvel e-mail |
| Tâches | Toujours faites par une personne |
| Modification de l’enregistrement | Ne supprime ni ne crée jamais d'enregistrement |
| Rela et les assistants IA connectés | Peuvent préparer ces étapes, mais pas les activer |
| Un propriétaire ou un administrateur quitte l'espace de travail | Ce qu'il a activé s'arrête jusqu'à ce qu'un autre propriétaire ou administrateur le vérifie |
