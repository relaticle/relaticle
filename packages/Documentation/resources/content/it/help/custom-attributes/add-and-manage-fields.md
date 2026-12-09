---
title: Aggiungi, modifica, disattiva, elimina attributi
description: Aggiungi un attributo in Impostazioni dello spazio di lavoro, Attributi personalizzati. Disattivalo per ritirarlo con i suoi valori, poi eliminalo da Inattivo.
order: 2
updated: "2026-12-06"
related: [help/custom-attributes/field-types-you-can-add, help/custom-attributes/control-where-a-field-appears, help/getting-started/use-custom-attributes]
source: 262c88238877
---

Aggiungi un attributo in **Impostazioni dello spazio di lavoro**, **Attributi personalizzati** con **Aggiungi attributo**, dandogli un nome di massimo {{ fact:attributes.max_name_length }} caratteri, e cambialo con **Modifica** nel menu della sua riga. Per toglierne uno da lì, prima scegli **Disattiva**, che conserva i suoi valori, poi **Elimina** dal gruppo **Inattivo**, che cancella ogni valore per sempre.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro**, poi sulla scheda **Attributi personalizzati**.
2. Scegli il tipo di record a sinistra, ad esempio **Aziende** o **Opportunità**.
3. Fai clic su **Aggiungi attributo**, scegli un **Tipo** e scrivi un **Nome**.
4. Per un tipo a scelta, fai clic su **Aggiungi opzione** una volta per ogni scelta e dalle un nome.
5. Attiva le impostazioni che il tipo offre, come **Attiva i colori delle opzioni**, poi fai clic su **Crea**.
::::

![La scheda degli attributi personalizzati delle aziende, con Domains segnato come System e Unique, poi LinkedIn, ICP, Customer Tier e VAT Number](/help-assets/custom-attributes/add-and-manage-fields-1.png)

L'attributo compare subito nei moduli, nelle pagine dei record e negli elenchi di quel tipo di record, per tutti nello spazio di lavoro. Da un elenco o da una bacheca puoi anche fare clic su **Impostazioni della vista**, **Aggiungi attributo alla vista**, **Crea nuovo attributo** per aggiungerne uno con meno impostazioni.

## Modifica e riordina

Scegli **Modifica** nel menu di una riga per aprire **Modifica attributo**, poi fai clic su **Salva modifiche**. Puoi cambiare il nome (tranne su un attributo di sistema), le impostazioni e le opzioni, ma non il **Tipo**. Trascina una riga dalla sua maniglia per riordinare gli attributi: moduli e pagine dei record seguono quell'ordine.

## Disattiva ed elimina

**Disattiva** sposta un attributo nel gruppo **Inattivo** in fondo alla tabella. Sparisce da moduli, pagine dei record, elenchi, filtri e da Rela, l'assistente IA integrato, e ogni valore salvato viene conservato. **Attiva** nello stesso menu lo riporta indietro con i suoi valori.

**Elimina** compare solo nel menu di un attributo inattivo. La finestra conta i record che hanno un valore per quell'attributo. Dopo che fai clic su **Elimina l'attributo**, l'attributo, le sue opzioni e ogni valore che i record avevano per lui spariscono, e niente li riporta indietro.

Puoi anche chiedere a Rela di eliminare un attributo, e ogni passaggio attende l'approvazione. {{ fact:roles.can.fields.manage }} Rela rifiuta un attributo di sistema e un attributo attivo per cui i record hanno ancora valori. Per quest'ultimo propone prima la disattivazione, poi l'eliminazione. Un attributo attivo per cui nessun record ha un valore, Rela può eliminarlo subito.

## Attributi di sistema

Un badge **Sistema** segna **Email** sulle persone, **Domini** sulle aziende, **Importo**, **Data di chiusura** e **Fase** sulle opportunità, **Stato** e **Priorità** sulle attività e **Testo** sulle note. Il menu della loro riga offre solo **Modifica**, dove puoi cambiare le impostazioni e le opzioni di un menu a tendina come **Fase**. Non puoi rinominarli, disattivarli o eliminarli.

Ogni altro attributo offre anche **Disattiva**, e puoi rinominarlo. Vale anche per quelli inclusi in Relaticle, come **Qualifica**, **Telefono** e **LinkedIn** sulle persone e **ICP** sulle aziende.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nomi | Fino a {{ fact:attributes.max_name_length }} caratteri. Un nome già usato su quel tipo di record, con qualsiasi combinazione di maiuscole e minuscole, viene rifiutato |
| Tipo | Fisso dopo il salvataggio dell'attributo |
| Attributi per tipo di record | {{ fact:attributes.max_per_record_type }}, contando gli attributi inattivi e di sistema |
| Eliminazione | Nella pagina delle impostazioni, solo dal gruppo **Inattivo**. Sempre definitiva, senza annullamento |
| Attributi di sistema | Non si possono rinominare, cambiare di tipo, disattivare o eliminare |
