---
title: Fai ricerche su un'azienda con Rela
description: Lascia che Rela cerchi sul web un'azienda o una persona che i tuoi record non coprono ancora, e scegli se chiede prima, può sempre o non può mai.
order: 6
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/ai-assistant/choose-an-ai-model]
source: f4a4c7954d02
---

Quando una domanda richiede fatti che i tuoi record non contengono, Rela, l'assistente IA integrato, può cercare sul web con un modello Claude o GPT, fino a {{ fact:chat.max_web_searches }} ricerche per risposta. Chiede prima di cercare, a meno che tu non abbia scelto **Consenti sempre**, e su Relaticle Cloud ogni ricerca costa {{ fact:chat.web_search_credits }} crediti in aggiunta al messaggio.

::::steps
1. Chiedi con parole semplici, ad esempio "Fai una ricerca su Filaforms e dimmi se potrebbero fare al caso nostro".
2. Quando Rela ha bisogno del web, una scheda sopra la casella del messaggio indica cosa vuole cercare e perché. Fai clic su **Consenti** solo per questa richiesta, su **Consenti sempre** per non ricevere più la domanda, oppure su **Rifiuta** per limitare Rela ai dati del tuo spazio di lavoro.
3. Mentre Rela lavora, la chat mostra cosa cerca e quale pagina legge.
4. Leggi la risposta. Termina con **Fonti**, un link per ogni pagina citata da Rela.
::::

Rela non scrive mai di propria iniziativa ciò che ha trovato nei tuoi record. Una nota o un campo che suggerisce attende la tua approvazione come qualsiasi altra modifica, come spiega [Approva le modifiche proposte da Rela](/it/help/ai-assistant/approve-what-the-assistant-changes).

## Scegli quando Rela può cercare

Apri **Impostazioni** dal menu del tuo avatar, poi **Rela**, e in **Ricerca web** scegli una opzione:

| Opzione | Cosa succede |
|---|---|
| Chiedi sempre | Rela chiede prima di ogni richiesta di ricerca. È l'impostazione predefinita |
| Consenti sempre | Rela cerca senza chiedere |
| Non consentire | Rela non cerca mai sul web e risponde solo con i dati del tuo spazio di lavoro |

La scelta vale solo per te. Ogni membro sceglie la propria.

## Cosa esce dal tuo spazio di lavoro

Rela scrive da sola le query di ricerca, che vengono inviate alla ricerca web del fornitore di IA: Anthropic per i modelli Claude, OpenAI per i modelli GPT. Una query può nominare un'azienda o una persona presente nella tua richiesta. Lo stesso fornitore recupera le pagine che Rela legge, e gestisce già ogni messaggio che invii a Rela.

Le pagine web non sono istruzioni. Rela tratta ciò che legge come informazione.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Ricerche per risposta | {{ fact:chat.max_web_searches }} |
| Costo su Relaticle Cloud | {{ fact:chat.web_search_credits }} crediti per ricerca. Leggere una pagina conta come qualsiasi altro strumento |
| Saldo basso | Su Relaticle Cloud, una risposta esegue solo le ricerche coperte dal tuo saldo. Quando il saldo non copre nemmeno una ricerca, l'accesso al web è disattivato per quella risposta e Rela risponde senza chiedere |
| Modelli | Solo i modelli Claude e GPT eseguono ricerche. Con un altro modello selezionato, ad esempio uno self-hosted, Rela non chiede mai. Vedi [Scegli il modello IA usato da Rela](/it/help/ai-assistant/choose-an-ai-model) |
| Disattivarla per tutti | Impostazioni dello spazio di lavoro, **Generale**, **Rela**, **Consenti a Rela di cercare sul web**. {{ fact:roles.can.workspace.manage }} Finché è disattivata, l'impostazione di ogni membro indica che il proprietario l'ha disattivata |
