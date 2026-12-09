---
title: Raccogli lead da un modulo web
description: Relaticle non ha un form builder. Maxforms si collega a Relaticle Cloud e trasforma ogni invio in record collegati che attivi per ogni modulo.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, docs/rest-api/overview, help/ai-assistant/connect-claude-or-chatgpt]
source: 3dcf8b068089
---

Maxforms, un form builder, si collega a Relaticle Cloud e trasforma ogni invio di un modulo in record collegati che attivi per ogni modulo: un'azienda, una persona, un'opportunità, una nota e un'attività. Collegalo dalla scheda **Integrate** del modulo in Maxforms, poi approvalo una volta in Relaticle con **Autorizza**.

:::who
{{ fact:roles.can.records.create }} Maxforms scrive come la persona che lo ha collegato.
:::

::::steps
1. In Maxforms, apri la scheda **Integrate** del modulo, trova il riquadro **Relaticle** e fai clic su **Connect**.
2. Fai clic su **Connect New Account** e accedi a Relaticle se ti viene chiesto.
3. Nella schermata di Relaticle, scegli lo spazio di lavoro sotto **Quale spazio di lavoro?** se fai parte di più di uno, poi fai clic su **Autorizza**.
4. Di nuovo in Maxforms, sotto **What each submission creates**, attiva i record che vuoi, come **Create Company**, e associa ogni attributo di Relaticle a una risposta del modulo. I tuoi attributi personalizzati compaiono accanto a quelli predefiniti.
5. Salva, invia un modulo di prova e apri i nuovi record in Relaticle.
::::

Maxforms mostra le sue etichette in inglese.

## Cosa crea un invio

| Record | Cosa contiene di solito |
|---|---|
| Azienda | L'organizzazione di chi invia il modulo |
| Persona | Chi invia il modulo, collegato all'azienda |
| Opportunità | Ciò che il modulo apre, collegata all'azienda e alla persona |
| Nota | Le risposte, allegate ai record qui sopra |
| Attività | Un follow-up, allegato allo stesso modo |

Un modulo che richiede solo una persona e una nota crea solo questi due record.

## Evita persone e aziende duplicate

Maxforms può trovare una persona o un'azienda che hai già invece di aggiungerne una seconda. Le persone corrispondono per **Email** e le aziende per **Domini**, perché nessun record condivide un'email o un dominio con un altro.

Nelle impostazioni Relaticle del modulo in Maxforms, associa la risposta email del modulo a **Email**, poi scegli **Email** sotto **Match existing people by**. Fai lo stesso con **Domini** per le aziende. Chi invia di nuovo il modulo aggiorna così la sua persona e la sua azienda, mentre opportunità, nota e attività vengono aggiunte nuove ogni volta.

## Vedi o revoca il collegamento

Apri **Token di accesso** dal menu del tuo avatar. Maxforms compare sotto **Connettori IA** con lo spazio di lavoro in cui scrive. **Revoca** chiude subito il suo accesso per ogni modulo che hai collegato, e i nuovi invii non arrivano finché non lo colleghi di nuovo.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Form builder | Relaticle non ha un form builder proprio. Il modulo si trova in [Maxforms](https://maxforms.com/integrations/relaticle) |
| Solo Relaticle Cloud | Maxforms non può collegarsi a un'installazione self-hosted. Un'installazione self-hosted può ricevere i dati dei moduli tramite la [REST API](/it/developers/rest-api#upsert-di-una-persona-o-di-unazienda), i cui endpoint di upsert aggiornano una persona o un'azienda in base a un attributo univoco |
| Autorizzazioni | Maxforms chiede di leggere i tuoi record e di crearli e aggiornarli. Non può eliminare nulla |
| Uno spazio di lavoro | Ogni collegamento scrive nell'unico spazio di lavoro scelto con **Autorizza** |
| Spazi di lavoro in pausa | Non puoi scegliere uno spazio di lavoro in pausa. Gli invii verso uno spazio di lavoro che va in pausa in seguito non riescono finché non viene riattivato l'abbonamento |
| Aggiornamenti | Vengono aggiornate solo persone e aziende. Opportunità, note e attività vengono aggiunte nuove a ogni invio |
