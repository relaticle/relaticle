---
title: Voir les résultats d'une séquence
description: Lisez le taux de réponse et le taux de contact, comparez les étapes et les collègues, choisissez une période et exportez les personnes derrière les chiffres.
order: 6
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/share-a-sequence, help/records/export-your-data]
source: ba0f8b96d1e5
---

Ouvrez la séquence, cliquez sur **Destinataires**, puis sur **Bilan**. Vous voyez combien de personnes ont répondu, combien ont atteint chaque étape et pourquoi les exécutions ont pris fin.

:::who
{{ fact:roles.can.records.view }}
:::

![Le bilan d'une séquence avec le taux de réponse, le taux de contact, les personnes à chaque étape et un graphique des personnes qui ont commencé chaque semaine](/help-assets/sequences/see-the-results-of-a-sequence-1.png)

## Lire les deux taux

| Taux | Ce qu'il compte |
|---|---|
| **Taux de réponse** | Les personnes qui ont répondu, parmi celles qui ont reçu un e-mail |
| **Taux de contact** | Les personnes que vous avez jointes, parmi celles qui ont commencé. Une réponse, une réunion planifiée et **Contact établi** comptent tous les trois |

Par exemple, 40 personnes commencent et 30 d'entre elles ont déjà reçu un e-mail. 6 répondent, et vous en joignez 4 autres par téléphone. Le taux de réponse est de 20 %, soit 6 sur 30. Le taux de contact est de 25 %, soit 10 sur 40.

Chaque personne compte une seule fois dans un taux, même si elle a suivi la séquence deux fois.

## Comparer les étapes et les collègues

Le tableau des étapes montre combien de personnes ont atteint chaque étape, et combien de celles qui ont reçu son e-mail y ont répondu.

Quand plusieurs membres ont des personnes dans la séquence, un second tableau montre les taux de chaque responsable.

**Enregistré** compte ce qui s'est passé, comme les e-mails envoyés, les réponses et les désabonnements. **Terminé parce que** montre pourquoi les exécutions ont pris fin. Cliquez sur un nombre pour lister les personnes qu'il compte. Le graphique montre les personnes selon la semaine où elles ont commencé.

## Choisir une période

Cliquez sur **Début à tout moment** et choisissez les 30, 90 ou 365 derniers jours, ou saisissez **Du** et **Au**. La période porte sur le jour où la personne a été inscrite, et non sur celui de sa réponse.

## Exporter la liste

Cliquez sur **Exporter** pour obtenir les personnes de la liste dans un fichier. Les filtres et la recherche s'appliquent. Chaque ligne contient l'enregistrement, la personne, l'adresse e-mail, le responsable, le statut, la raison de la fin de l'exécution, le nombre d'e-mails envoyés et les dates.

Le fichier arrive dans votre **Boîte de réception**, comme tout autre [export](/fr/help/records/export-your-data). {{ fact:roles.can.data.export }}

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Aucune boîte mail connectée | Relaticle ne peut pas trouver les réponses, il n'y a donc pas de taux de réponse |
| Réponses tardives | Comptent jusqu'à {{ fact:sequences.listen_days }} jours après la dernière étape. Une réunion après la fin ne compte pas |
| Ouvertures et clics | Ne sont pas suivis |
| Enregistrements supprimés | Exclus de tous les nombres. Une ligne sous les tableaux indique combien il y en a |
