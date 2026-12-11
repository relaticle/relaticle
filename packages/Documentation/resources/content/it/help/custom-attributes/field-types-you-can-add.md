---
title: Tipi di attributo che puoi aggiungere
description: Aggiungi attributi di testo, numero, valuta, email, telefono, link, data, scelta, sì o no, colore e collegamento a record. Il tipo resta fisso.
order: 1
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/control-where-a-field-appears, help/custom-attributes/edit-the-options-in-a-select-field]
source: b40531b11df3
---

Puoi aggiungere attributi di testo, numero, valuta, email, telefono, link, data, scelta, sì o no, colore e collegamento a un record. Il **Tipo** che scegli decide come i valori vengono inseriti, mostrati, filtrati e ordinati, e non si può cambiare dopo che hai salvato l'attributo.

## Testo e numeri

| Tipo | Usalo per |
|---|---|
| Testo | Un valore breve su una riga, come una regione o una partita IVA |
| Area di testo | Qualche riga di testo semplice |
| Editor di testo formattato | Testo formattato con titoli ed elenchi |
| Numero | Un numero semplice, come il numero di dipendenti o un punteggio |
| Valuta | Un importo in una valuta. **Impostazioni valuta** definisce la **Valuta**, la **Visualizzazione** come simbolo o codice e le **Cifre decimali** |

## Email, telefono e web

| Tipo | Usalo per |
|---|---|
| Email | Indirizzi email, con controllo del formato |
| Numero di telefono | Numeri di telefono |
| Link | Indirizzi web, come un sito o un profilo LinkedIn |

## Date

| Tipo | Usalo per |
|---|---|
| Data | Un giorno, come una data di rinnovo |
| Data e ora | Un giorno e un orario, come una chiamata demo |

## Scelte

Ognuno di questi tipi tranne Inserimento tag ha bisogno di almeno un'opzione prima che **Crea** lo salvi. [Modifica le opzioni di un attributo a scelta](/it/help/custom-attributes/edit-the-options-in-a-select-field) spiega come cambiarle dopo.

| Tipo | Usalo per |
|---|---|
| Menu a tendina | Una scelta da un elenco, come un livello o un settore |
| Stato | Una scelta da un elenco, come la fase di un rinnovo. Ogni opzione può avere una **Categoria**: Non iniziato, Iniziato, Completato o Annullato |
| Selezione multipla | Più scelte da un elenco |
| Pulsanti di opzione | Una scelta, con tutte le opzioni visibili insieme |
| Pulsanti di selezione | Una scelta, mostrata come una fila di pulsanti |
| Elenco di caselle di controllo | Più spunte da un elenco fisso |
| Inserimento tag | Tag scritti liberamente, con le opzioni che aggiungi proposte come suggerimenti |

## Sì o no, colore e collegamenti a record

| Tipo | Usalo per |
|---|---|
| Casella di controllo | Una singola spunta |
| Interruttore | Un interruttore acceso o spento, come un indicatore ICP sulle aziende |
| Selettore colore | Un valore di colore |
| Record | Un collegamento a senso unico a un altro record. **Tipo di record collegato** imposta a quale tipo di record punta |
| Relazione | Un collegamento che entrambi i record possono mostrare. **Quanti record** imposta quanti record contiene ciascun lato. Compila il campo **Nome su**, ad esempio **Nome su aziende**, per mostrare il collegamento anche sul tipo collegato |

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Cambiare il tipo | Non è possibile dopo il salvataggio dell'attributo. Aggiungi invece un nuovo attributo con il tipo giusto |
| Dominio | Solo l'attributo predefinito **Domini** sulle aziende ha questo tipo. Non puoi aggiungerne uno |
| Più valori per record | Solo Email, Numero di telefono, Link e Record offrono **Consenti più valori** |
| Filtri | Gli attributi di tipo Area di testo, Editor di testo formattato e Selettore colore non si possono filtrare, e nemmeno un attributo cifrato in passato |
| Ordinamento | Gli attributi di tipo Email, Numero di telefono, Link, Selezione multipla, Elenco di caselle di controllo, Inserimento tag e Record non si possono ordinare, né **Domini** né nulla che non si possa filtrare |
| Caricamento di file | Nessun tipo conserva file |
