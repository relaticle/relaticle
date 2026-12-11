---
title: Types d'attributs disponibles
description: Ajoutez des attributs texte, nombre, devise, e-mail, téléphone, lien, date, choix, oui ou non, couleur et lien vers un enregistrement. Le type reste fixe.
order: 1
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/control-where-a-field-appears, help/custom-attributes/edit-the-options-in-a-select-field]
source: b40531b11df3
---

Vous pouvez ajouter des attributs texte, nombre, devise, e-mail, téléphone, lien, date, choix, oui ou non, couleur et lien vers un enregistrement. Le **Type** choisi décide comment les valeurs sont saisies, affichées, filtrées et triées, et il ne peut plus changer une fois l'attribut enregistré.

## Texte et nombres

| Type | À utiliser pour |
|---|---|
| Texte | Une valeur courte sur une ligne, comme une région ou un numéro de TVA |
| Texte long | Quelques lignes de texte brut |
| Éditeur de texte enrichi | Du texte mis en forme, avec titres et listes |
| Nombre | Un nombre simple, comme un effectif ou un score |
| Devise | Un montant dans une devise. **Paramètres de devise** fixent la **Devise**, l'**Affichage** en symbole ou en code et le **Nombre de décimales** |

## E-mail, téléphone et web

| Type | À utiliser pour |
|---|---|
| E-mail | Des adresses e-mail, au format vérifié |
| Numéro de téléphone | Des numéros de téléphone |
| Lien | Des adresses web, comme un site ou un profil LinkedIn |

## Dates

| Type | À utiliser pour |
|---|---|
| Date | Un jour, comme une date de renouvellement |
| Date et heure | Un jour et une heure, comme une démonstration |

## Choix

Chacun de ces types, sauf Étiquettes, demande au moins une option avant que **Créer** l'enregistre. [Modifier les options d'un attribut de sélection](/fr/help/custom-attributes/edit-the-options-in-a-select-field) explique comment les changer ensuite.

| Type | À utiliser pour |
|---|---|
| Liste déroulante | Un choix dans une liste, comme un niveau ou un secteur |
| Statut | Un choix dans une liste, comme l'étape d'un renouvellement. Chaque option peut avoir une **Catégorie** : Pas commencé, Commencé, Terminé ou Annulé |
| Sélection multiple | Plusieurs choix dans une liste |
| Boutons radio | Un choix, avec toutes les options visibles à la fois |
| Boutons à bascule | Un choix, affiché comme une rangée de boutons |
| Liste de cases à cocher | Plusieurs cases dans une liste fixe |
| Étiquettes | Des tags saisis librement, vos options étant proposées en suggestions |

## Oui ou non, couleur et liens vers des enregistrements

| Type | À utiliser pour |
|---|---|
| Case à cocher | Une seule case |
| Interrupteur | Un interrupteur marche et arrêt, comme une marque ICP sur les entreprises |
| Sélecteur de couleur | Une valeur de couleur |
| Enregistrement | Un lien à sens unique vers un autre enregistrement. **Type d'enregistrement lié** fixe le type d'enregistrement visé |
| Relation | Un lien que les deux enregistrements peuvent afficher. **Combien d'enregistrements** fixe le nombre d'enregistrements de chaque côté. Remplissez le champ **Nom sur**, par exemple **Nom sur entreprises**, pour afficher aussi le lien sur le type lié |

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Changer de type | Impossible une fois l'attribut enregistré. Ajoutez plutôt un nouvel attribut du bon type |
| Domaine | Seul l'attribut intégré **Domaines** des entreprises a ce type. Vous ne pouvez pas en ajouter |
| Plusieurs valeurs par enregistrement | Seuls E-mail, Numéro de téléphone, Lien et Enregistrement proposent **Autoriser plusieurs valeurs** |
| Filtrage | Les attributs Texte long, Éditeur de texte enrichi et Sélecteur de couleur ne se filtrent pas, pas plus qu'un ancien attribut chiffré |
| Tri | Les attributs E-mail, Numéro de téléphone, Lien, Sélection multiple, Liste de cases à cocher, Étiquettes et Enregistrement ne se trient pas, ni **Domaines**, ni ce qui ne se filtre pas |
| Téléversement de fichier | Aucun type ne stocke de fichiers |
