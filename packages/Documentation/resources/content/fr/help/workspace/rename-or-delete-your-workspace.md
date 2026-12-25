---
title: Renommer, créer, supprimer un espace de travail
description: Le propriétaire renomme un espace de travail et le supprime avec un délai pour annuler. Créer un espace de travail en ouvre un autre, avec ses enregistrements.
order: 2
updated: "2026-12-25"
related: [help/workspace/manage-members-and-roles, help/workspace/billing-and-plans, help/records/export-your-data]
source: 363f1b7bb71d
---

Le propriétaire renomme un espace de travail dans **Paramètres de l'espace de travail**, **Général**, et l'y supprime avec {{ fact:deletion.grace_days }} jours pour annuler, sauf s'il est personnel ou facturé directement par Relaticle. **Créer un espace de travail**, dans son menu, en ouvre un autre avec ses propres enregistrements, membres et offre ; vous pouvez posséder jusqu'à {{ fact:workspaces.max_owned }} espaces de travail.

## Le renommer

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail**. L'onglet **Général** s'ouvre.
2. Modifiez **Nom de l'espace de travail**, **Identifiant d'URL de l'espace de travail** ou les deux. L'identifiant n'accepte que des lettres minuscules, des chiffres et des tirets.
3. Cliquez sur **Enregistrer**.
::::

![La section du nom avec les champs du nom et de l'identifiant d'URL de l'espace de travail, le préfixe d'URL et l'indication de format](/help-assets/workspace/rename-or-delete-your-workspace-1.png)

L'identifiant est la partie de chaque URL de l'espace de travail qui suit le domaine. Les anciens liens et favoris cessent de fonctionner dès que vous le changez, partagez donc la nouvelle adresse.

Quand votre offre comprend les séquences, les propriétaires et les administrateurs trouvent aussi **Adresse postale** dans cet onglet. Elle figure sous chaque e-mail qu'une [séquence](/fr/help/sequences/let-steps-run-without-a-person#ce-que-contient-chaque-e-mail) envoie.

## Créer un autre espace de travail

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Créer un espace de travail**.
2. Remplissez les champs **Nom de l'entreprise** et **Identifiant de l'espace de travail**, qui devient l'identifiant d'URL, puis cliquez sur **Continuer**.
3. Si une étape de boîte mail apparaît, connectez-en une ou passez-la. Choisissez ensuite l'usage que vous ferez de Relaticle, invitez votre équipe si vous le souhaitez, et cliquez sur **Commencer**.
::::

Les enregistrements, les attributs personnalisés, les membres et les offres restent dans l'espace de travail auquel ils appartiennent. Votre profil et vos paramètres de connexion sont les mêmes partout. Le menu sous le nom de l'espace de travail liste chaque espace de travail dont vous êtes membre, et un clic sur l'un d'eux vous y amène.

## Le supprimer

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Dans **Paramètres de l'espace de travail**, **Général**, descendez jusqu'à la section **Supprimer l'espace de travail** et cliquez sur **Supprimer l'espace de travail**.
2. Cliquez de nouveau sur **Supprimer l'espace de travail** dans la boîte de dialogue. La section affiche alors la date de suppression et le bouton **Annuler la suppression**.
::::

Après {{ fact:deletion.grace_days }} jours, l'espace de travail, ses enregistrements et ses attributs personnalisés sont supprimés définitivement. Si vous voulez les garder, exportez-les avant, comme l'explique [Exporter vos enregistrements en CSV ou Excel](/fr/help/records/export-your-data). Programmer la suppression révoque aussi toutes les invitations en attente, et sur Relaticle Cloud elle résilie l'abonnement à la fin de la période payée.

Cliquez sur **Annuler la suppression**, puis sur **Confirmer**, pour garder l'espace de travail et toutes ses données. Sur Relaticle Cloud, cela ne réactive pas l'abonnement résilié. Tant que la période payée n'est pas terminée, choisissez sur la page **Facturation** le bouton au nom de votre offre, par exemple **Conserver Cloud Pro**. Une fois qu'elle est terminée, abonnez-vous de nouveau.

Vous ne pouvez pas supprimer votre espace de travail personnel d'origine depuis cette page. Il est supprimé avec votre compte.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Qui | Seul le propriétaire renomme ou supprime un espace de travail, et lui seul voit **Supprimer l'espace de travail** |
| Espace de travail personnel | Le premier espace de travail que vous avez créé ne peut pas être supprimé ici, la section n'y apparaît donc pas |
| Offre facturée par Relaticle | L'espace de travail ne peut pas être supprimé tant que nous n'avons pas mis fin à l'offre |
| Délai | {{ fact:deletion.grace_days }} jours, après quoi la suppression est irréversible |
| Espaces de travail dont vous êtes propriétaire | Jusqu'à {{ fact:workspaces.max_owned }}. **Créer un espace de travail** affiche alors « Limite d'espaces de travail atteinte » |
| Nom | Ne peut pas contenir de lien web. Un simple domaine comme `acme.com` est accepté |
| Identifiant d'URL | Lettres minuscules, chiffres et tirets, pas déjà pris par un autre espace de travail ni réservé |
| Invitations | Aucune ne peut être envoyée tant qu'une suppression est programmée |
