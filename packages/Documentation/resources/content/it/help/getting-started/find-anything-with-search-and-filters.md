---
title: Trova tutto con ricerca e filtri
description: Premi ⌘K per cercare ogni record per nome o titolo, oppure usa Filtra sopra un elenco per restringerlo per attributo. Una vista salvata conserva i filtri.
order: 7
updated: "2026-12-06"
related: [help/getting-started/use-custom-attributes, help/records/export-your-data, help/getting-started/import-your-existing-data]
source: e6de3592dde9
---

Premi **⌘K** (**Ctrl K** su Windows e Linux) o fai clic su **Ricerca** nella barra laterale per trovare qualsiasi record per nome o titolo. Per restringere invece un elenco, fai clic su **Filtra** sopra di esso e scegli un attributo e una condizione.

::::steps
1. Premi **⌘K**, o fai clic su **Ricerca** nella barra laterale.
2. Scrivi una parte qualsiasi di un nome. I risultati compaiono raggruppati per tipo di record, come **Aziende**, **Persone** e **Opportunità**.
3. Fai clic su un risultato per aprirlo.
::::

![La ricerca nella barra laterale con Lin digitato e i risultati raggruppati sotto Companies (Linear, Duolingo), Opportunities (Linear Enterprise Rollout, Stripe Billing Migration) e People (Ingrid Lindqvist)](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

## Filtra un elenco

::::steps
1. Apri un elenco, come **Opportunità**, e fai clic su **Filtra** nella riga sopra. Quando c'è già un filtro, il pulsante diventa **+**.
2. Scegli un attributo. Scrivi per restringere l'elenco degli attributi.
3. Scegli una condizione, come **è tra**, **entro** o **maggiore di**.
4. Inserisci o scegli un valore. L'elenco si aggiorna quando il filtro è completo.
::::

![La riga dei filtri sopra l'elenco Opportunities con tre chip: Stage is any of Qualification, Proposal/Price Quote, Close Date in the next 60 days e Amount greater than $16,000.00](/help-assets/getting-started/find-anything-with-search-and-filters-2.png)

Ogni filtro compare come chip. Fai clic sul suo attributo, sulla condizione o sul valore per cambiarlo, oppure fai clic su **⋮** sul chip, poi su **Rimuovi filtro**. Un record deve soddisfare tutti i chip per restare nell'elenco. Quando i filtri nascondono tutti i record, fai clic su **Rimuovi filtri**.

Gli elenchi **Aziende**, **Persone**, **Opportunità** e **Attività** e la vista **Tutte le note** non hanno una casella di ricerca. Per trovare lì un record per nome, filtra su **Nome** (**Titolo** per attività e note) con **contiene**. Una casella **Cerca** c'è invece nella vista **Schede** delle note e nelle schede **Persone**, **Attività** e **Note** di un record.

## Date che restano relative

Scegli **da meno di**, **entro** o **nel corso di** per filtrare per un periodo, come i prossimi 60 giorni o questo mese, in giorni, settimane, mesi, trimestri o anni. Una vista salvata mantiene il periodo relativo, così si sposta con il calendario. **Oggi** funziona allo stesso modo.

Un attributo che contiene membri mostra te per primo, con il tuo nome seguito da **(io)**.

## Record eliminati

**Record eliminati** si trova in fondo all'elenco degli attributi. Il suo chip mostra i record eliminati insieme agli altri (**inclusi**) o da soli (**solo questi**). Fai clic sulla seconda parte del chip per passare dall'uno all'altro. Lo vedi solo se hai il permesso di vedere i record eliminati.

## Ordina e raggruppa

Fai clic su **Ordina** e scegli la colonna in base a cui ordinare l'elenco. **Aggiungi ordinamento** risolve i pari merito con un'altra colonna, e per cambiare quale ordinamento viene prima trascini una riga dalla sua maniglia. Ogni riga passa da crescente a decrescente, e la sua X la rimuove.

In **Attività**, **Raggruppa** raggruppa l'elenco per stato o priorità.

## Viste salvate

Una vista si salva da sola. Se cambi un filtro, un ordinamento, un raggruppamento, una colonna o il nome di una colonna mentre una vista è aperta, la vista conserva la modifica. Per creare un'altra vista da quello che vedi, apri il selettore delle viste, come **Tutte le opportunità**, e scegli **Crea nuova vista**.

Il selettore elenca le tue viste, comprese quelle predefinite: **Tutte le aziende** e simili, più **Pipeline** in Opportunità, **Bacheca** in Attività e **Schede** in Note. Trascina una riga per riordinare l'elenco, oppure usa **Sposta su** e **Sposta giù** nel suo menu. La vista in cima è quella con cui si apre una pagina quando ci arrivi dalla barra laterale.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Cosa legge la ricerca | Solo nomi e titoli. Un indirizzo email, un dominio o il testo di una nota non trovano nulla. Filtra invece l'elenco su quell'attributo |
| Attributi che non puoi filtrare | Gli attributi Area di testo, Editor di testo formattato e Selettore colore, quelli crittografati più vecchi e quelli disattivati. Una colonna che hai nascosto si può comunque filtrare |
| Combinare i filtri | I chip si combinano con AND. Per OR e NOT, usa l'oggetto `filter` accettato dall'API REST, dal server MCP e da Rela, l'assistente AI integrato. [Il riferimento MCP](/it/developers/mcp/reference) descrive la sintassi |
| Viste | Una vista è solo tua. I tuoi colleghi hanno le loro |
