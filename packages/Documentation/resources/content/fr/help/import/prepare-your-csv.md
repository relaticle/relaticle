---
title: Préparer votre fichier CSV
description: Enregistrez un CSV UTF-8, noms de colonnes en première ligne et un enregistrement par ligne, et nommez chaque colonne comme l'attribut qu'elle remplit.
order: 1
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/getting-started/import-your-existing-data]
source: 17842c21dd90
---

Enregistrez le fichier au format CSV UTF-8, avec les noms de colonnes en première ligne et un enregistrement par ligne, jusqu'à {{ fact:import.max_rows }} lignes et {{ fact:import.max_file_size }}. Nommez chaque colonne comme l'attribut qu'elle remplit, pour que l'import l'associe tout seul.

::::steps
1. Gardez un seul type d'enregistrement dans le fichier : {{ fact:import.record_types }}. Chaque liste a son propre import.
2. Écrivez les noms de colonnes en première ligne. Une colonne qui porte le nom d'un attribut, comme `Nom`, `Domaines` ou `Poste`, s'y associe toute seule. [Colonnes importables par type d'enregistrement](/fr/help/import/what-each-record-type-needs) les liste.
3. Écrivez chaque valeur au format de son attribut, d'après le tableau ci-dessous.
4. Enregistrez au format CSV UTF-8. Dans Excel, choisissez **Fichier**, **Enregistrer sous**, puis **CSV UTF-8**.
::::

## Formats des valeurs

| Type d'attribut | Écrivez | Exemple |
|---|---|---|
| Texte, Lien | La valeur telle qu'elle doit s'afficher | `Head of Product` |
| Nombre, Devise | Des chiffres, sans symbole monétaire ni séparateur de milliers | `24000.50` |
| Date | `AAAA-MM-JJ`. Les dates avec le jour ou le mois en premier fonctionnent aussi si vous choisissez **Européen** ou **Américain** à l'étape **Vérifier** | `2027-02-15` |
| Date et heure | `AAAA-MM-JJ HH:MM:SS`, lue dans votre propre fuseau horaire | `2027-01-10 09:00:00` |
| E-mail, Domaines | Une ou plusieurs valeurs, séparées par des virgules | `karim@ramp.com, k@ramp.com` |
| Numéro de téléphone | Le numéro tel qu'il doit s'afficher | `+1 212 555 0101` |
| Liste déroulante, Boutons radio, Boutons à bascule | Le libellé d'une option, quelle que soit la casse | `Qualification` |
| Sélection multiple, Liste de cases à cocher | Des libellés d'options, séparés par des virgules | `Referral, Event` |
| Saisie de tags | Des tags séparés par des virgules. Un nouveau tag s'ajoute à la liste | `enterprise, renewal` |
| Case à cocher, Interrupteur | `true`, `false`, `yes`, `no`, `1` ou `0` | `yes` |

Mettez entre guillemets une valeur qui contient une virgule : `"Acme, Inc."`. Une cellule vide laisse cet attribut vide sur un nouvel enregistrement.

## Partir d'un export

Un export de la même liste fait un bon modèle. Cliquez sur **Importer / Exporter**, puis sur l'export de cette liste. Sa colonne `ID` s'associe à **ID de l'enregistrement**, ce qui [met à jour ces enregistrements](/fr/help/import/update-existing-records) au lieu d'ajouter des copies, et chaque attribut personnalisé a sa propre colonne. Les colonnes de lien comme **Responsable** contiennent des noms plutôt que des ID ou des e-mails : écartez-les à l'étape **Associer** avec leur **×**. Supprimez les lignes que vous ne modifiez pas, modifiez les autres et importez le fichier.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Fichier | Un seul fichier CSV, jusqu'à {{ fact:import.max_rows }} lignes et {{ fact:import.max_file_size }}. Découpez un fichier plus grand et importez chaque partie |
| Encodage | UTF-8 uniquement. Un autre encodage est refusé au téléversement, avec la première ligne illisible |
| Noms de colonnes | Seuls les lettres de a à z, les chiffres, les espaces, `-` et `_` sont conservés : la colonne `Téléphone` devient `Tlphone` et doit être associée à la main. Deux colonnes du même nom sont refusées, et une colonne sans nom devient `Column_1`, `Column_2`, et ainsi de suite |
| Lignes vides | Ignorées, où qu'elles soient dans le fichier |
| Types d'enregistrements | Un par fichier |
| Dates | Un format par colonne : ISO, Européen ou Américain |
| Nombres | Un séparateur décimal par colonne. Avec **Point**, `1.500` se lit 1,5 : choisissez **Virgule** pour un fichier qui écrit `1.500,00` |
