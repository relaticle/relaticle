---
title: Mettre à jour des enregistrements par import
description: Une ligne qui correspond par ID de l'enregistrement, e-mail, téléphone ou domaine met à jour l'enregistrement sans le copier. Les notes sont toujours ajoutées.
order: 3
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/records/export-your-data]
source: 0301a74420b0
---

Un import met à jour un enregistrement au lieu d'ajouter une copie quand une ligne lui correspond : les personnes par ID de l'enregistrement, e-mail ou téléphone, les entreprises par ID de l'enregistrement ou domaine, les opportunités et les tâches par ID de l'enregistrement. Avant **Démarrer l'import**, le récapitulatif indique combien d'enregistrements seront créés et mis à jour.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Mettez une colonne de correspondance dans le fichier : une colonne `ID` issue d'un export, ou les e-mails des personnes ou les domaines des entreprises.
2. Téléversez le fichier. À l'étape **Associer**, vérifiez que la colonne est associée à **ID de l'enregistrement**, **E-mails**, **Numéro de téléphone** ou **Domaines**.
3. À l'étape **Vérifier**, corrigez ou ignorez les valeurs que l'import signale, puis cliquez sur **Continuer**.
4. Lisez le récapitulatif. S'il indique une mise à jour, cela signifie qu'une ligne a trouvé son enregistrement. Cliquez sur **Démarrer l'import**, puis sur **Lancer l'import** pour confirmer.
::::

Si plusieurs colonnes de correspondance sont associées, l'import n'utilise que la première parmi l'ID de l'enregistrement, l'e-mail, le domaine et le téléphone, pour toutes les lignes. Un fichier sans colonne de correspondance pour son type d'enregistrement ouvre **Évitez de créer des enregistrements en double** quand vous cliquez sur **Continuer** à l'étape **Associer**. Cliquez sur **Retour** pour en associer une, ou sur **Continuer sans association** pour ajouter chaque ligne comme nouvelle.

## Ce que change une mise à jour

| Dans le fichier | Ce qui arrive à l'enregistrement |
|---|---|
| Une valeur dans une colonne associée | Remplace la valeur enregistrée |
| Une cellule vide dans une colonne associée | Vide cet attribut. Le nom, le titre et les liens gardent leur valeur |
| Une colonne que vous n'avez pas associée, ou une valeur ignorée à l'étape **Vérifier** | Laisse la valeur enregistrée telle quelle |
| De nouveaux e-mails, domaines ou options de sélection multiple | S'ajoutent à ceux que l'enregistrement a déjà |
| Des enregistrements dans une colonne qui en lie plusieurs | S'ajoutent à ceux qu'il lie déjà. Une colonne qui lie un seul enregistrement le remplace |
| Deux lignes qui correspondent au même enregistrement | La ligne suivante met à jour ce que la précédente a écrit |
| Un ID de l'enregistrement qui ne correspond à aucun enregistrement | La ligne est ignorée. L'**Historique des imports** la compte dans **Ignorés** |

## Mettre à jour depuis un export

La correspondance la plus sûre est l'ID de l'enregistrement, car deux enregistrements n'ont jamais le même.

1. Exportez la liste, comme dans [Exporter vos enregistrements en CSV ou Excel](/fr/help/records/export-your-data). Le fichier a une colonne `ID`.
2. Modifiez les valeurs, supprimez les lignes que vous ne modifiez pas, et gardez `ID` tel quel.
3. Importez le fichier. `ID` s'associe tout seul à **ID de l'enregistrement**.

```
ID,Name,Email,Job Title
01m912vg8j39v9w3t9sx8ff1t3,Karim Atiyeh,karim.atiyeh@ramp.com,
```

Cette ligne a ajouté `karim.atiyeh@ramp.com` à côté du premier e-mail de Karim et a vidé son poste. Si une ligne du fichier a un `ID`, une ligne avec un `ID` vide est ignorée. Importez les nouveaux enregistrements dans un fichier à part.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Opportunités et tâches | Correspondance par ID de l'enregistrement uniquement |
| Notes | Jamais mises à jour. Chaque ligne ajoute une note, même avec une colonne `ID` |
| Enregistrements supprimés | Jamais trouvés. Une ligne dont l'ID de l'enregistrement appartient à un enregistrement supprimé est ignorée. Une ligne dont l'e-mail, le téléphone ou le domaine appartient à l'un d'eux ajoute un nouvel enregistrement |
| Annulation | Impossible. Importez d'abord quelques lignes et vérifiez-les |
| E-mails et domaines d'autres enregistrements | Une adresse e-mail ou un domaine ne peut appartenir qu'à un seul enregistrement. Une ligne qui correspond à un enregistrement par ID mais porte l'e-mail ou le domaine d'un autre échoue, et apparaît sous **Télécharger les lignes en échec** |
