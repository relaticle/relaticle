---
title: Tout trouver avec la recherche et les filtres
description: Appuyez sur ⌘K pour chercher un enregistrement par son nom ou son titre, ou sur Filtrer pour réduire une liste par attribut. Une vue garde vos filtres.
order: 7
updated: "2026-12-04"
related: [help/getting-started/use-custom-fields, help/records/export-your-data, help/getting-started/import-your-existing-data]
source: 2417025dced0
---

Appuyez sur **⌘K** (**Ctrl K** sous Windows et Linux) ou cliquez sur **Rechercher** dans la barre latérale pour trouver un enregistrement par son nom ou son titre. Pour réduire une liste, cliquez plutôt sur **Filtrer** au-dessus et choisissez un attribut et une condition.

::::steps
1. Appuyez sur **⌘K**, ou cliquez sur **Rechercher** dans la barre latérale.
2. Saisissez une partie d'un nom. Les résultats apparaissent regroupés par type d'enregistrement, comme **Entreprises**, **Personnes** et **Opportunités**.
3. Cliquez sur un résultat pour l'ouvrir.
::::

![La recherche de la barre latérale avec Lin saisi, et des résultats regroupés sous Companies (Linear, Duolingo), Opportunities (Linear Enterprise Rollout, Stripe Billing Migration) et People (Ingrid Lindqvist)](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

## Filtrer une liste

::::steps
1. Ouvrez une liste, comme **Opportunités**, et cliquez sur **Filtrer** dans la ligne au-dessus. Une fois un filtre posé, le bouton affiche **+**.
2. Choisissez un attribut. Saisissez du texte pour réduire la liste des attributs.
3. Choisissez une condition, comme **est l'un de**, **dans moins de** ou **supérieur à**.
4. Saisissez ou choisissez une valeur. La liste se met à jour dès que le filtre est complet.
::::

![La ligne de filtres au-dessus de la liste Opportunities avec trois puces : Stage is any of Qualification, Proposal/Price Quote, Close Date in the next 60 days et Amount greater than $16,000.00](/help-assets/getting-started/find-anything-with-search-and-filters-2.png)

Chaque filtre s'affiche sous forme de puce. Cliquez sur son attribut, sa condition ou sa valeur pour le modifier, ou cliquez sur **⋮** sur la puce, puis sur **Retirer le filtre**. Un enregistrement doit correspondre à toutes les puces pour rester dans la liste. Quand les filtres masquent tous les enregistrements, cliquez sur **Effacer les filtres**.

Les listes **Entreprises**, **Personnes**, **Opportunités** et **Tâches** et la vue **Toutes les notes** n'ont pas de champ de recherche. Pour y trouver un enregistrement par son nom, filtrez sur **Nom** (**Titre** pour les tâches et les notes) avec **contient**. La vue **Cartes** des notes et les onglets **Personnes**, **Tâches** et **Notes** d'un enregistrement ont, eux, un champ **Rechercher**.

## Des dates qui restent relatives

Choisissez **il y a moins de**, **dans moins de** ou **tombe** pour filtrer sur une période, comme les 60 prochains jours ou ce mois-ci, en jours, semaines, mois, trimestres ou années. Une vue enregistrée garde la période relative, qui avance donc avec le calendrier. **Aujourd'hui** fonctionne de la même façon.

Un attribut qui contient des membres vous affiche en premier, avec votre nom suivi de **(moi)**.

## Enregistrements supprimés

**Enregistrements supprimés** se trouve en bas de la liste des attributs. Sa puce affiche les enregistrements supprimés avec les autres (**inclus**) ou seuls (**uniquement**). Cliquez sur la seconde partie de la puce pour basculer. Vous ne la voyez que si vous avez le droit de voir les enregistrements supprimés.

## Trier et grouper

Cliquez sur **Trier** et choisissez la colonne selon laquelle trier la liste. **Ajouter un tri** départage les égalités avec une autre colonne, et vous faites glisser une ligne par sa poignée pour changer l'ordre des tris. Chaque ligne bascule entre croissant et décroissant, et son X la retire.

Sur **Tâches**, **Grouper** regroupe la liste par statut ou par priorité.

## Vues enregistrées

Une vue s'enregistre toute seule. Modifiez un filtre, un tri, un regroupement, une colonne ou un nom de colonne pendant qu'une vue est ouverte, et la vue garde la modification. Pour démarrer une autre vue à partir de ce qui est affiché, ouvrez le sélecteur de vues, comme **Toutes les opportunités**, et choisissez **Créer une vue**.

Le sélecteur liste vos vues, dont les vues intégrées : **Toutes les entreprises** et les autres, plus **Pipeline** sur Opportunités, **Board** sur Tâches et **Cartes** sur Notes. Faites glisser une ligne pour réordonner la liste, ou utilisez **Monter** et **Descendre** dans son menu. La vue du haut est celle qu'une page ouvre quand vous venez de la barre latérale.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Ce que lit la recherche | Les noms et les titres seulement. Une adresse e-mail, un domaine ou le texte d'une note ne trouvent rien. Filtrez plutôt la liste sur cet attribut |
| Attributs non filtrables | Les attributs Zone de texte, Éditeur de texte enrichi et Sélecteur de couleur, les attributs chiffrés et ceux désactivés. Un attribut n'a pas besoin de **Visible dans la liste** pour être filtré |
| Combiner les filtres | Les puces se combinent avec ET. Pour OU et NON, utilisez l'objet `filter` qu'acceptent l'API REST, le MCP server et Rela, l'assistant IA intégré. [Appeler les outils MCP et filtrer](/fr/developers/mcp/reference) en donne la syntaxe |
| Vues | Une vue n'appartient qu'à vous. Votre équipe garde les siennes |
