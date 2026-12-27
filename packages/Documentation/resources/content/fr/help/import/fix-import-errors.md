---
title: Corriger les erreurs d'import
description: Ce que signifie chaque téléversement refusé ou valeur signalée, comment la corriger ou l'ignorer à l'étape Vérifier, et récupérer les lignes en échec.
order: 4
updated: "2026-12-27"
related: [help/import/prepare-your-csv, help/import/what-each-record-type-needs, help/import/update-existing-records]
source: 9ceceecabd5b
---

Corrigez ou ignorez chaque valeur que l'import signale à l'étape **Vérifier** avant de cliquer sur **Démarrer l'import**, car une valeur encore signalée n'est pas importée. Les lignes qui échouent pendant l'import reviennent sous forme de CSV avec **Télécharger les lignes en échec** : vous les corrigez et n'importez que ces lignes.

:::who
{{ fact:roles.can.data.import }}
:::

## Le téléversement est refusé

Le message s'affiche sous la zone de téléversement.

| Message | Correction |
|---|---|
| Maximum {{ fact:import.max_rows }} lignes autorisées. | Découpez le fichier en parties de {{ fact:import.max_rows }} lignes au plus et importez chacune |
| La ligne 2 n'est pas du texte UTF-8. Dans Excel, choisissez Fichier > Enregistrer sous > CSV UTF-8, puis importez à nouveau le fichier. | Enregistrez le fichier au format CSV UTF-8, comme l'indique le message, et téléversez-le de nouveau |
| La première ligne est lue comme noms de colonnes et ce fichier n'a aucune ligne en dessous. Ajoutez un enregistrement par ligne, puis importez à nouveau le fichier. | Écrivez les noms de colonnes en première ligne et, en dessous, un enregistrement par ligne |
| CSV file is empty | Le fichier n'a pas de noms de colonnes. Exportez-le de nouveau depuis sa source. Ce message s'affiche en anglais |
| Noms de colonnes en double détectés. | Renommez l'une des colonnes qui portent le même nom |

Un fichier de plus de {{ fact:import.max_file_size }} est refusé au téléversement. Découpez-le de la même façon.

## L'étape Associer ne continue pas

| Ce que vous voyez | Correction |
|---|---|
| **Obligatoire : Nom** (ou **Titre**) et **Continuer** désactivé | Associez une colonne à Nom, ou à Titre pour les tâches et les notes |
| **Évitez de créer des enregistrements en double** | Cliquez sur **Retour** et associez une colonne de correspondance, ou sur **Continuer sans association** pour ajouter chaque ligne comme nouvelle. Voir [Mettre à jour des enregistrements par import](/fr/help/import/update-existing-records) |
| Une colonne n'a pas été associée | Ouvrez sa liste **Associer à** et choisissez l'attribut |

## Valeurs signalées à l'étape Vérifier

Une valeur signalée porte un signe d'avertissement, et sa colonne a un point dans la liste de gauche. Ouvrez la colonne et son onglet **À vérifier**, puis pointez le signe d'avertissement pour lire le message.

::::steps
1. Remplacez la valeur par la bonne, ou choisissez une option pour un attribut de sélection. La correction s'applique à chaque ligne qui contient cette valeur et la déplace dans **Modifiés**.
2. Ou cliquez sur **Ignorer cette valeur** pour importer ces lignes sans elle. Elle passe dans **Ignorés**.
3. Cliquez sur **Continuer** quand **À vérifier** affiche 0 dans chaque colonne.
::::

| Message | Correction |
|---|---|
| Le champ E-mails doit être une adresse e-mail valide. | Corrigez l'adresse ou ignorez-la |
| Format de nombre invalide. Attendu : Point | Retirez les lettres et les symboles monétaires. Si le fichier écrit `24,50`, réglez **Séparateur décimal** sur **Virgule** |
| Choix invalide. Valeurs possibles : ... | Choisissez l'une des options listées, ou ajoutez d'abord l'option à l'attribut et téléversez de nouveau |
| Format de date invalide. Attendu : Norme ISO | Réglez **Format de date** sur **Européen** (jour en premier) ou **Américain** (mois en premier). Corrigez ensuite chaque date encore signalée |
| Cet attribut accepte au plus 5 valeurs. | La cellule contient plus de valeurs que le **Nombre maximal de valeurs** de l'attribut. Ignorez-la, retirez les valeurs en trop dans le fichier ou augmentez le maximum dans **Attributs personnalisés**, puis téléversez à nouveau |
| Aucune correspondance pour « ramp.com » dans ID de l'enregistrement (Entreprise) | La colonne contient des domaines, pas des ID. Revenez avec **Retour** à l'étape **Associer** et choisissez **Domaine** sous **Faire correspondre par** |
| La valeur doit être vrai ou faux (acceptés : true, false, 1, 0, yes, no). | Écrivez `true`, `false`, `yes`, `no`, `1` ou `0` |

Une date comme `03/04/2027` se lit 3 avril avec **Européen** et 4 mars avec **Américain** : réglez le format avant de corriger quoi que ce soit. Les dates écrites `AAAA-MM-JJ` ne se lisent que d'une seule façon.

## Lignes qui échouent pendant l'import

**Import terminé** compte les lignes en échec, et **Télécharger les lignes en échec** les renvoie dans un CSV avec vos colonnes et une colonne **Erreur d'import**. Le même fichier reste disponible dans **Paramètres de l'espace de travail**, **Historique des imports**, **Lignes en échec**. Corrigez ces lignes et n'importez qu'elles. Les lignes réussies sont déjà enregistrées.

| Erreur d'import | Correction |
|---|---|
| Name is required and was empty. | Renseignez le nom. Une cellule obligatoire vide n'est pas signalée à l'étape **Vérifier** |
| Une date qui n'est pas valide pour le format choisi | Écrivez la date au format `AAAA-MM-JJ`, réglez **Format de date** sur **Norme ISO** pour cette colonne et importez de nouveau la ligne |
| Une valeur qu'un autre enregistrement possède déjà | Une adresse e-mail ou un domaine ne peut appartenir qu'à un seul enregistrement. Retirez la valeur ou faites plutôt correspondre la ligne à cet enregistrement |

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Annulation | Impossible. Importez d'abord quelques lignes et vérifiez-les |
| Valeurs signalées laissées telles quelles | Non importées, sans erreur. Un nouvel enregistrement laisse l'attribut vide, une mise à jour garde la valeur enregistrée, et un Nom ou un Titre signalé fait échouer une nouvelle ligne |
| Dates corrigées | Une date corrigée à l'étape **Vérifier** s'importe quel que soit le **Format de date** |
| Fichier | Jusqu'à {{ fact:import.max_rows }} lignes et {{ fact:import.max_file_size }}. Voir [Préparer votre fichier CSV](/fr/help/import/prepare-your-csv) |
| Historique | L'**Historique des imports** liste chaque import avec ses lignes totales, créées, mises à jour, ignorées et en échec |
