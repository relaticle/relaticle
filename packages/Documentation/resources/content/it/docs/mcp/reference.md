---
title: Chiamare i tool MCP e filtrare i record
description: Ogni tool del server MCP di Relaticle, il linguaggio dei filtri dei tool di elenco, le risorse di schema, il prompt CRM Overview e i limiti di frequenza.
order: 7
updated: "2026-12-25"
related: [docs/mcp/overview, docs/mcp/any-mcp-client, docs/rest-api/overview]
source: c92d47c97595
---

Il server MCP di Relaticle offre {{ fact:mcp.tool_count }} tool per i record, le sequenze di follow-up, le email e i file di uno spazio di lavoro. I tool di elenco per aziende, persone, opportunità, attività e note restituiscono fino a 25 record per pagina e accettano un `filter` JSON con un massimo di 20 condizioni.

## Tool disponibili

Il server fornisce {{ fact:mcp.tool_count }} tool. Coprono il contesto dell'account, la ricerca tra entità, l'analisi dello spazio di lavoro, il CRUD completo su cinque entità del CRM, la gestione delle relazioni, le sequenze di follow-up, il caricamento di file, la lettura delle email sincronizzate, la gestione delle bozze email e l'invio e la programmazione delle email. Una connessione senza accesso alle email vede {{ fact:mcp.tool_count_without_email }} tool.

### Ricerca tra entità

{{ fact:mcp.tools.discovery }}

### Account

{{ fact:mcp.tools.account }}

### Analisi dello spazio di lavoro

{{ fact:mcp.tools.workspace }}

### Aziende

{{ fact:mcp.tools.companies }}

### Persone

{{ fact:mcp.tools.people }}

### Opportunità

{{ fact:mcp.tools.opportunities }}

### Attività

{{ fact:mcp.tools.tasks }}

### Note

{{ fact:mcp.tools.notes }}

### Sequenze

Una sequenza è un elenco ordinato di passaggi, ciascuno preceduto da un'attesa: un'email, un'attività, una nota o una modifica del record. Una chiamata è un'attività il cui titolo lo dice. Un passaggio di email o attività diventa un'attività per un membro dello spazio di lavoro, a meno che un passaggio email sia impostato per essere eseguito senza una persona. Un passaggio di nota e un passaggio di modifica scrivono nel record dell'esecuzione senza una persona. Nessuno strumento invia, approva o ritenta un'email di una sequenza. La lettura richiede l'accesso in lettura. L'iscrizione richiede anche la creazione. La pubblicazione o l'aggiornamento di un'iscrizione richiedono l'aggiornamento, e il salvataggio di una bozza richiede tutti e tre. Duplicare, archiviare, ripristinare o eliminare richiede questi tre permessi e quello di eliminazione.

Un tool vede e modifica una sequenza solo fin dove il suo utente può farlo nell'app. Condividere una sequenza, aggiungere file a un'email, iscrivere più di {{ fact:sequences.max_records }} record in una chiamata ed esportare si fanno solo nell'app.

{{ fact:mcp.tools.sequences }}

Su Relaticle Cloud questi tool richiedono un piano a pagamento. Senza, ogni chiamata restituisce un errore che lo dice.

I tool di scrittura accettano fino a {{ fact:sequences.max_records }} record in `records` e restituiscono un risultato per record, nell'ordine di invio. Un record rifiutato contiene `error`, quindi leggi ogni risultato.

`list-sequences-tool` filtra per `status` (`draft`, `on`, `off` o `archived`), `author_id` e `favorite`, e ordina per `name`, `created_at`, `last_activity` o `in_progress`. Esclude le sequenze archiviate, a meno che tu non chieda quello stato.

`manage-sequences-tool` accetta il comando `duplicated`, `archived`, `restored` o `deleted`. Una copia è una nuova bozza con gli stessi passaggi, le stesse impostazioni e la stessa descrizione, senza persone, attivazione né permesso per le caselle. `archived` disattiva la sequenza. Le persone che ne fanno parte vanno avanti, a meno che tu non passi `stop_runs: true`, quindi chiedi all'utente. `restored` la lascia disattivata. `deleted` funziona solo per una sequenza mai pubblicata.

Per iscrivere un record, chiama `preview-enrollment-tool` e passa ogni `record` restituito a `enroll-records-tool` con un `request_id`. Ogni risultato contiene una `disposition`: `started`, `pending`, `existing`, `review` o `skip`. Solo `started` e `pending` indicano che esiste un'iscrizione. Gli altri tre non contengono `error`. `request_id` è una chiave di idempotenza, nell'iscrizione e in `update-sequence-run-tool`: una ripetizione con lo stesso id non cambia nulla e restituisce l'iscrizione nel suo stato attuale. Usa un nuovo id per ogni nuovo tentativo, anche dopo `review`.

Quando una persona ha più indirizzi, l'anteprima indica `review` e li elenca in `addresses`. Passa quello scelto dall'utente come `address`, oppure una stringa vuota per nessuno. `starts_on` imposta il giorno da cui viene pianificato il primo passaggio. `mailbox_id` imposta la casella da cui partono le email: una casella dell'utente stesso, presa da `list-email-accounts-tool`, che l'utente ha consentito per la sequenza nell'app. Senza `mailbox_id`, invia la casella predefinita del responsabile dell'iscrizione. Nessun tool può usare o chiedere la casella di un collega.

`publish-sequence-tool` pubblica la bozza salvata e imposta `accept_starts`. Per attivare o disattivare le nuove iscrizioni senza pubblicare le modifiche della bozza, passa `publish: false` insieme ad `accept_starts`.

Un passaggio email può avere `subject` e `body`. Scrivi una variabile come `{{recipient.first_name}}`, oppure `{{recipient.first_name|there}}` per usare un testo alternativo quando il valore è vuoto. `get-sequence-tool` elenca tutte le variabili dell’area di lavoro in `variables`. `preview-enrollment-tool` restituisce il testo compilato per ogni record in `messages`. I valori vengono compilati di nuovo quando un passaggio è in scadenza. Un numero, una data o una scelta mostrati nell’anteprima sono protetti: se cambiano dopo l’iscrizione, l’esecuzione segnala `review_needed` con un `hold`, e il responsabile verifica il nuovo valore nell’app.

Un passaggio email può anche contenere fino a {{ fact:sequences.max_prompts }} testi che l’IA scrive per ogni persona. Dai al passaggio i `prompts`. Ognuno prende un `id`, cioè un nuovo ULID, una `instruction` e una `length`, che è `sentence` o `paragraph`. Metti `{{ai.<id>}}` nel punto del `body` in cui va il testo. Nel `subject` viene rifiutato, e non accetta un valore alternativo. Ometti `prompts` per mantenere i testi del passaggio. Un testo che il `body` non nomina più viene rimosso. L’IA scrive ogni testo una sola volta, alla scadenza del passaggio, in base ai dati del record. Un’anteprima mostra l’istruzione. Una persona legge il testo prima che l’email parta, quindi un passaggio con `mode` `automatic` non si può pubblicare con un testo IA. Su Relaticle Cloud, ogni testo usa 1 credito IA per ogni persona.

Tre impostazioni di `save-sequence-tool` riguardano le email di una sequenza. Con `one_conversation`, attiva all’inizio, ogni email risponde alla precedente, con “Re:” e il primo oggetto. `signature`, attiva all’inizio, aggiunge la firma predefinita della casella di invio. `unsubscribe` sceglie il testo del link per annullare l’iscrizione: `default`, `short`, `polite` o `person`. La firma e il link compaiono sotto le email eseguite senza una persona.

Una sequenza può terminare un’esecuzione da sola. `save-sequence-tool` accetta `exit_on_meeting` ed `exit_stages`, e `get-sequence-tool` elenca le fasi disponibili in `exit_stage_options`. Una risposta in una conversazione collegata all’esecuzione la termina sempre. Un’email inviata da Relaticle è collegata da sola. Lo è anche un’email che una persona ha inviato all’indirizzo dell’esecuzione dalla casella collegata dell’assegnatario o del responsabile, e quell’email registra anche come fatto il passaggio email aperto. Un’esecuzione terminata così segnala `replied`, `meeting_booked` o `stage_reached`.

Quando un’email o una riunione può appartenere a un’esecuzione, l’esecuzione va in pausa e segnala `match_needed` con un `match`. Il suo `reason` è `ambiguous`, `automatic`, `conversation`, `new_email` o `report`. `new_email` significa che la persona ha scritto una nuova email invece di rispondere. Per una risposta o una riunione, chiedi all’utente se riguardava l’esecuzione. `update-sequence-run-tool` accetta poi `contacted` per sì, che termina l’esecuzione, o `resumed` per no, che la fa continuare da dove era. Una possibile mancata consegna viene confermata dal responsabile nell’app. Senza una risposta, l’esecuzione termina come `finished` dopo {{ fact:sequences.listen_days }} giorni. Una risposta automatica in inglese che indica una data di rientro imposta invece `resumes_at`: l’esecuzione riprende da sola il giorno dopo quella data.

Una sequenza può proporre record da sola. `save-sequence-tool` accetta `trigger`: un’azienda, una persona o un’opportunità che viene creata, oppure un campo a scelta singola di una di esse che passa a un’opzione. Può avere un `filter` e gli interruttori `imports` e `mailbox`. Le modifiche fatte nell’app, tramite l’API, tramite MCP e dall’assistente contano sempre. Salvare o pubblicare un trigger non attiva nulla. Un proprietario o un amministratore lo attiva nell’app per ogni versione pubblicata, e non propone mai record che corrispondevano già prima. `get-sequence-tool` restituisce il suo stato in `entry` (`none`, `off`, `review`, `automatic`, `fallback` o `blocked`) ed elenca in `entry.proposals` i record che attendono una persona, ciascuno con il motivo della corrispondenza. Un trigger è `blocked` quando nessuno di coloro che lo hanno attivato può ancora iscrivere record. Allora non propone nulla finché un proprietario o un amministratore non lo attiva di nuovo nell’app. Una proposta non avvia nulla. Per avviarne una, visualizza l’anteprima e iscrivi il suo record come qualsiasi altro, il che risponde alla proposta. Nessuno strumento attiva un trigger né lo imposta per avviarsi da solo.

Un passaggio email può essere impostato per essere eseguito senza una persona. Assegnagli il `mode` `draft`, che prepara l’email perché il mittente la verifichi, o `automatic`, che la invia. Nessuno strumento può consentirlo. Dopo la pubblicazione, un proprietario o un amministratore verifica e attiva la versione nell’app, e ogni responsabile di un’iscrizione vi consente la propria casella. Finché la versione non è attiva, `save-sequence-tool`, `publish-sequence-tool` e `get-sequence-tool` restituiscono `automation`, una `automation_note` e una `review_url` da dare all’utente. Iscrivere un record a una versione di questo tipo, o riprenderne l’esecuzione, richiede una connessione con accesso all’invio di email, e l’esecuzione resta legata a quella connessione. Una connessione può fare entrambe le cose solo quando il suo utente è il responsabile dell’iscrizione, e un passaggio di questo tipo non può essere riassegnato. Quando la versione pubblicata crea solo attività mentre una versione precedente resta attivata per record in corso, `automation` vale `earlier`.

Quando un passaggio di questo tipo è in scadenza e supera ogni controllo, produce una sola email, inviata dalla casella scelta al momento dell’iscrizione. Con `draft`, l’esecuzione segnala `approval_needed` finché quel mittente non approva il messaggio esatto nell’app. Il mittente può prima modificare lì il messaggio, solo per questo destinatario. L’esito `skipped` non invia nulla e continua con il passaggio successivo, a meno che il passaggio sia obbligatorio. Con `automatic`, o dopo l’approvazione, l’esecuzione segnala `queued`. Avanza solo quando l’email risulta registrata come inviata, a partire dal momento in cui è partita davvero. `list-sequence-runs-tool` restituisce l’email in `delivery`: il suo `state` (`review`, `queued`, `sending`, `sent`, `failed`, `uncertain` o `cancelled`), il `sender`, il `recipient` e l’`error` di un invio non riuscito. Mettere in pausa o fermare l’esecuzione annulla un’email ancora in coda, e mai una già consegnata al provider di posta. Quando un controllo non riesce, non viene inviato nulla e l’esecuzione segnala `automation_held` con un `automation_hold`. Il motivo `send_failed` significa che il provider di posta ha rifiutato l’email: il responsabile corregge ciò che indica `delivery.error` e controlla di nuovo nell’app, e la stessa email viene messa in coda per il prossimo orario di invio. Il motivo `uncertain` significa che il provider può aver accettato l’email senza confermarlo. Non viene mai inviata di nuovo da sola. Il responsabile guarda nella cartella della posta inviata, poi la segna come inviata o la invia di nuovo nell’app.

Un passaggio di tipo `note` aggiunge una nota con il suo `body` al record dell'esecuzione. Un passaggio di tipo `update` imposta o cancella campi di quel record. Passa `entity` (`company`, `people` o `opportunity`) e `changes`, che accetta `name` e `custom_attributes`, dove `null` cancella un valore. Entrambi i tipi vengono eseguiti a nome del proprietario dell'iscrizione, quindi la versione pubblicata richiede la stessa attivazione nell'app. Non richiedono una casella di posta, e una connessione non richiede l'accesso all'invio di email per una versione che non invia email. Un passaggio di modifica non sovrascrive mai un valore cambiato dopo l'inizio dell'esecuzione. L'esecuzione riporta allora `automation_held` con il motivo `change_conflict`, e `change` elenca ogni campo con il valore all'iscrizione, quello attuale e quello proposto. Solo il proprietario dell'iscrizione conferma la modifica, nell'app. Il risultato `skipped` mantiene il valore attuale.

`update-sequence-run-tool` accetta il comando `opted_out` quando un destinatario ha chiesto di non ricevere altre email. Mette l’indirizzo dell’iscrizione nella lista di esclusione dello spazio di lavoro. Nessun passaggio email eseguito senza una persona viene più inviato a quell’indirizzo, in nessuna sequenza, e un promemoria diventa comunque un’attività. L’iscrizione mantiene il suo stato, e una senza indirizzo rifiuta il comando. Un destinatario può anche annullare l’iscrizione dal link nell’email, e una mancata consegna permanente mette l’indirizzo nella lista. Un indirizzo che ha annullato l’iscrizione dal link vi resta. Un proprietario o un amministratore può rimuovere ogni altro indirizzo, nell’app. `list-sequence-runs-tool` segnala `suppressed` per un indirizzo così. Un passaggio in scadenza verso di esso viene trattenuto con il motivo `suppressed`, e `skipped` lo salta a meno che il passaggio sia obbligatorio. Un passaggio di questo tipo in scadenza per un’iscrizione senza indirizzo viene trattenuto con il motivo `address`, e `skipped` lo salta allo stesso modo. `preview-enrollment-tool` indica `review` per un indirizzo soppresso quando la versione ha passaggi eseguiti senza una persona. Quando la versione crea solo attività, il record parte e porta un avviso sotto `notices`. Un rapporto di consegna che non dice chiaramente che l’indirizzo è fallito in modo permanente segnala `match_needed`, come una risposta incerta.

Un passaggio email può attendere un momento prima di proseguire. L’esecuzione segnala allora `wait`. Un promemoria segnala solo `ai_text`:

| `wait` | Che cosa attende il passaggio |
|---|---|
| `sync_stale` | Che la casella di invio sincronizzi la posta in arrivo, così una risposta può ancora fermare l’esecuzione |
| `signals` | Che la nuova posta in arrivo venga controllata per trovare risposte |
| `pace` | Il suo turno. Le email delle sequenze partono da una casella ad almeno {{ fact:sequences.gap_minutes }} minuti l’una dall’altra, durante gli orari di invio, prima i follow-up |
| `conversation` | Che Outlook colleghi l’email precedente a cui risponde. Dopo un giorno parte come nuova email |
| `outbox_full` | Spazio nella posta in uscita del mittente |
| `outbox` | Che la posta in uscita invii l’email in coda |
| `ai_text` | Che l’IA scriva il testo per questa persona. Servono pochi minuti |
| `approval` | Che il mittente approvi l’email nell’app |

Tutte le attese tranne `approval` si risolvono da sole. Quando può mancare posta in arrivo, il passaggio viene trattenuto con un motivo che inizia con `sync_`. `automation_hold.recovery` indica allora che cosa fa il proprietario della casella nell’app, e `preview-enrollment-tool` indica `review` per quel proprietario finché non è fatto.

Quando l’IA non è riuscita a scrivere un testo, l’esecuzione segnala `automation_held` con il motivo `ai_failed`, o `ai_credits` se lo spazio di lavoro non ha più crediti IA. `automation_hold.recovery` è `retry_text`. Non è stato inviato nulla, e un testo non riuscito non usa alcun credito. Il responsabile verifica di nuovo nell’app, oppure `skipped` salta il passaggio a meno che non sia obbligatorio.

`sequence-report-tool` restituisce i totali di una sequenza sulle iscrizioni che l'utente può vedere. `from` e `to` sono il primo e l'ultimo giorno, come `YYYY-MM-DD`, e limitano il report alle iscrizioni iniziate tra i due. Senza di essi il report copre tutta la vita della sequenza. `statuses` conta ogni iscrizione una volta in base allo stato attuale: `waiting`, `review`, `paused`, `held`, `failed`, `active` o `finished`. I sette sommano a `runs` con qualsiasi filtro, e `opened` conta le iscrizioni aperte da tutti i filtri insieme. `events` conta gli esiti registrati e indica quante iscrizioni ne contengono uno: `emails_sent`, `replies`, `contacts_made`, `meetings`, `opt_outs` e `bounces`. `exits` suddivide le iscrizioni concluse in base al motivo per cui sono terminate. `contacts_made` conta le volte in cui una persona ha registrato di aver parlato con il destinatario, cosa che termina anche l'esecuzione come `contacted`. Un'uscita non è un successo. Ogni totale contiene `criteria`. Passali a `list-sequence-runs-tool` per ottenere le iscrizioni che lo compongono. Le iscrizioni senza responsabile compaiono con il valore `none` in `owner`.

Il report restituisce anche i tassi, ciascuno come `count` su `of`. Contano le persone, quindi una persona con più iscrizioni conta una volta.

| Campo | Che cosa contiene |
|---|---|
| `reply_rate` | Le persone che hanno risposto, tra quelle che hanno ricevuto un’email. `null` finché nessuna casella è collegata, perché allora non si può trovare alcuna risposta. Non leggerlo mai come 0% |
| `contact_rate` | Le persone la cui esecuzione è terminata come `contacted`, `replied` o `meeting_booked`, tra quelle che hanno iniziato |
| `steps` | Per ogni passaggio, le persone che lo hanno raggiunto, le email inviate e il tasso di risposta. Una risposta appartiene all’ultima email inviata prima di essa |
| `owners` | Per ogni responsabile, le iscrizioni e i due tassi |
| `weeks` | Le persone che hanno iniziato in ogni settimana, indicata dal suo lunedì, e quante di loro hanno risposto |
| `deleted` | Le iscrizioni il cui record o la cui persona è stata eliminata. Nessun altro numero le contiene |

### Email

Questi tool compaiono solo per una connessione a cui è stato dato l'accesso alle email. I tool di lettura mostrano le email sincronizzate che il suo utente può vedere, al livello di condivisione scelto dal proprietario della casella di posta, più le bozze e la posta in uscita dell'utente stesso. I tool per caselle di posta, bozze, invio e posta in uscita lavorano sulle caselle di posta e sulle email dell'utente stesso.

I due tool di lettura richiedono l'accesso in lettura. Il tool delle caselle di posta compare per una connessione autorizzata a scrivere bozze o a inviare, e i tre tool delle bozze per una connessione autorizzata a scrivere bozze. I tool di invio, annullamento, riprogrammazione e nuovo tentativo richiedono l'autorizzazione di invio e un ruolo che può inviare tramite un assistente. Un invio programmato non parte mai prima del periodo di attesa. Un'email va al massimo a {{ fact:mcp.email_max_recipients }} destinatari in totale tra A, CC e CCN. Un utente può avere fino a {{ fact:mcp.email_max_due }} email dell'assistente in partenza nelle prossime 24 ore. Le email programmate più avanti non contano per questo limite.

Un'email in coda resta legata alla connessione che l'ha messa in coda. Non viene inviata se quella connessione è stata revocata, eliminata o è scaduta entro l'orario di invio. Lo stesso accade se il ruolo del suo utente non consente più l'invio tramite un assistente. In quel caso resta nella posta in uscita sotto **Non riuscite**, con il motivo.

{{ fact:mcp.tools.email }}

### File

{{ fact:mcp.tools.files }}

I caricamenti restano in sospeso per 24 ore. Salvare un record il cui testo formattato incorpora il file lo assegna al record. I file non assegnati vengono eliminati.

## Elencare e scrivere record

I tool di elenco delle entità accettano `filter`, `sort`, `include`, `fields`, `compact_links`, `per_page` (predefinito 15, massimo 25) e `page`. `sort` è un oggetto con `field` e `direction` (`asc` o `desc`). `include` indica record collegati o conteggi di relazioni. Una relazione multipla restituisce al massimo 10 record per elemento, prima i più recenti, e `relationship_meta` ne indica il totale. Un tool di elenco rifiuta qualsiasi altro argomento. Per trovare record per parole in tutte le entità, usa il tool `search`.

Per un elenco più breve usa `"fields": ["name", "custom_attributes.amount"]`. Mantieni gli ID, gli URL e i conteggi richiesti. Un importo mancante restituisce `null`. Con `compact_links` su `true` vedi solo ID e nome dei record collegati, più la fase per le opportunità. Ometti entrambe le opzioni per tutti i dettagli.

`sort` accetta un campo nativo o un attributo personalizzato che contiene un solo valore. Un campo che contiene un elenco, come email, telefono, link o tag, non si può ordinare.

Le risposte degli elenchi includono `page`, `per_page`, `total`, `has_more` e `next_page`. I tool di creazione e aggiornamento accettano `custom_attributes` come coppie chiave-valore. Una scrittura salva un telefono in formato E.164, un dominio come host semplice e una data con ora come istante UTC. Una data senza ora scritta in un attributo data e ora viene salvata come inizio di quel giorno nel fuso orario dell'utente del token. Un'ora senza offset viene comunque letta come UTC.

Un attributo di collegamento a record accetta un elenco di ID di record, e l'elenco sostituisce tutti i collegamenti dell'attributo. Passa l'elenco completo. `[]` o `null` rimuove tutti i collegamenti. Alcuni collegamenti permettono a un record di appartenere a un solo altro record. Indicare un record che un altro record ha già non riesce e restituisce il nome di quel record. Per spostarlo, passa `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filtrare i record

Passa `filter` a un tool di elenco per restringere i record che restituisce. Un filtro è un oggetto JSON. La [REST API](/it/developers/rest-api) e Rela, l'assistente IA integrato, leggono lo stesso filtro.

Ogni chiave di un filtro è una di queste:

| Chiave | Significato |
|---|---|
| `$and`, `$or`, `$not` | Logica |
| `$eq`, `$in`, `$contains` e gli altri operatori | Una verifica sul campo o sulla relazione che li contiene |
| Un campo nativo come `name` o `created_at` | Una condizione su una delle colonne proprie del record |
| Una relazione come `company` o `assignees` | Una condizione sui record collegati |
| `custom_attributes` | Condizioni sui tuoi attributi personalizzati, per codice del campo |
| Un sottocampo come `domain` | Una parte di un valore email o link |

Una chiave che inizia con `$` è una parola chiave. Ogni altra chiave è un nome. Non esistono forme abbreviate: `{"stage": "Won"}` è un errore, e lo è anche un operatore senza il suo `$`.

Campi nativi e relazioni stanno al livello più alto. Gli attributi personalizzati stanno sotto `custom_attributes`, quindi un attributo personalizzato con codice `name` non entra mai in conflitto con il campo nativo `name`.

### Campi nativi e relazioni

| Entità | Nomi dei filtri |
|---|---|
| Aziende | Campi nativi `name`, `created_at`, `updated_at`, `creation_source`. Relazioni con record `people`, `opportunities`. Relazioni con membri `creator`, `accountOwner`. |
| Persone | Campi nativi `name`, `created_at`, `updated_at`, `creation_source`. Relazione con record `company`. Relazione con membri `creator`. |
| Opportunità | Campi nativi `name`, `created_at`, `updated_at`, `creation_source`, `stale_days`, `is_open`. Relazioni con record `company`, `contact`, `tasks`, `notes`. Relazione con membri `creator`. |
| Attività | Campi nativi `title`, `created_at`, `updated_at`, `creation_source`, `assigned_to_me`, `is_open`, `company_history`. Relazioni con record `companies`, `people`, `opportunities`. Relazioni con membri `creator`, `assignees`. |
| Note | Campi nativi `title`, `created_at`, `updated_at`, `creation_source`, `company_history`. Relazioni con record `companies`, `people`, `opportunities`. Relazione con membri `creator`. |

`is_open` accetta `{"$eq": true}` o `{"$eq": false}`. I record senza fase o stato contano come aperti. Per filtrare le opportunità con `is_open`, contrassegna una fase come vinta.

Per le opportunità aperte senza attività aperte, usa `{"is_open":{"$eq":true},"$not":{"tasks":{"is_open":{"$eq":true}}}}`. Passa lo stesso `filter` ad `aggregate-opportunities-tool` per conteggi e importi su tutte le pagine. Il riepilogo conta le opportunità aperte senza attività aperte e quelle senza attività né note. Contano solo i collegamenti diretti.

Per attività e note, `companies` cerca collegamenti diretti. Usa `{"company_history":{"$in":["01J8Z4Y6T5Q2M9N3B7K1W0X8VD"]}}` con l'ID di un'azienda per includere anche le sue persone e opportunità. Ogni risultato appare una volta con i suoi collegamenti diretti.

`name` e `title` accettano gli operatori di testo. `created_at` e `updated_at` accettano gli operatori di data e ora. Un operando di data è `YYYY-MM-DD` o una data con ora ISO 8601 come `2026-10-01T09:30:00Z`, e qualsiasi altro formato è un errore. Una data con ora e offset, come `2026-10-01T13:00:00+05:00`, viene letta come lo stesso istante in UTC. Una data senza ora copre l'intera giornata nel fuso orario dell'utente del token, restituito dal tool di identità, su questi campi e su un attributo personalizzato data e ora. `creation_source` è una scelta singola con i valori `web`, `sample`, `import`, `api`, `mcp`, `chat`, `mailbox`, `system` e `sequence`. `stale_days` trova le opportunità per giorni interi senza attività, come in `{"$gte": 30}`. `assigned_to_me` accetta `{"$eq": true}`.

### Combinare le condizioni

- Le chiavi di uno stesso oggetto si combinano in AND.
- `$or` accetta un elenco di oggetti condizione e restituisce i record che corrispondono ad almeno uno di essi.
- Anche `$and` accetta un elenco. Usalo quando un oggetto avrebbe bisogno di due chiavi `$or`.
- `$not` accetta un oggetto condizione. Restituisce ogni record che quell'oggetto non restituisce, compresi i record in cui il campo è vuoto.
- Un elenco `$and` o `$or` vuoto, un oggetto `$not` vuoto e un nodo di relazione vuoto sono errori. Un filtro vuoto equivale a nessun filtro.

### Filtrare tramite una relazione

Un nodo di relazione contiene la stessa grammatica dei filtri, applicata ai record collegati. I nomi al suo interno appartengono all'entità collegata.

- Le relazioni con record accettano `$in`, `$not_in` (ID dei record) e `$is_empty`, oppure condizioni sul record collegato.
- Le relazioni con membri accettano `$in`, `$not_in` (ID dei membri) e `$is_empty`. Nomi ed email dei membri non sono filtrabili. Chi ha lasciato lo spazio di lavoro conta come nessun membro, quindi un record che ha creato corrisponde a `{"creator": {"$is_empty": true}}`.
- Una relazione a molti corrisponde quando almeno un record collegato corrisponde. Ogni condizione in uno stesso nodo di relazione si applica allo stesso record collegato. Per trovare i record senza collegamenti, racchiudi il nodo in `$not`.
- Le relazioni si annidano al massimo su 2 livelli, come `company` e poi `people`.

### Operatori per tipo di campo

I campi nativi accettano gli operatori del tipo di campo a cui corrispondono. `$is_empty` accetta `true` o `false`.

| Tipo di campo | Operatori |
|---|---|
| Scelta singola (menu a tendina, stato, pulsanti di opzione, pulsanti di selezione), `creation_source` | `$eq`, `$in`, `$not_in`, `$is_empty` |
| Scelta multipla (selezione multipla, elenco di caselle di controllo), tag | `$has_any`, `$has_none`, `$is_empty` |
| Record, relazione | `$has_any`, `$has_none`, `$contains`, `$is_empty` |
| Email, telefono, link, dominio | `$has_any`, `$has_none`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Testo | `$eq`, `$in`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Numero, valuta, data, data e ora | `$eq`, `$gt`, `$gte`, `$lt`, `$lte`, `$is_empty` |
| Casella di controllo, interruttore | `$eq`, `$is_empty` |

I campi email e link accettano anche un sottocampo `domain` con `$in` e `$not_in`. Confronta il dominio di ogni valore, quindi `{"domain": {"$in": ["canva.com"]}}` trova ogni indirizzo su `canva.com`. Un dominio è un host semplice. Un percorso, un utente o una porta sono un errore.

I campi testo lungo, testo formattato e colore non accettano filtri. Lo stesso vale per un vecchio campo cifrato o per un campo inattivo.

### Come vengono confrontati i valori

- I valori di scelta accettano l'etichetta dell'opzione o il suo ID. Un'etichetta sconosciuta restituisce un errore con l'elenco delle etichette valide. Un'etichetta ambigua richiede l'ID dell'opzione.
- I valori email e link corrispondono senza distinzione tra maiuscole e minuscole. Un link corrisponde anche con o senza schema, quindi `acme.com/team` trova `https://acme.com/team`.
- I valori di dominio corrispondono come host semplice o come URL completo, con o senza `www.`, quindi `https://www.acme.com/about` trova `acme.com`.
- I valori di telefono corrispondono in qualsiasi formato. Un operando di telefono richiede il prefisso internazionale, come `+1 415 555 0100`. Un operando senza prefisso restituisce l'errore `phone_number needs a country code, for example +1 415 555 0100.`
- I tag corrispondono al valore salvato esatto.
- Un campo record o relazione accetta gli ID dei record a cui è collegato. `$contains` su questo campo trova una parte del nome di un record collegato.
- `$contains`, `$starts_with` e `$ends_with` ignorano maiuscole e minuscole. Su un campo con più valori, corrispondono quando un valore qualsiasi corrisponde. Confrontano l'operando così come è scritto con il valore così come è salvato. Un telefono è salvato come `+14155550100`, con un interno come `;ext=12` e senza spazi, quindi `+1415` corrisponde e `+1 415` no. Un link conserva lo schema solo se è stato scritto, quindi `https://acme` corrisponde a `https://acme.com/team` e `acme` no. Un dominio è salvato come host semplice, senza schema né `www.`.
- Su un campo di testo, `$eq` e `$in` confrontano l'intero valore, maiuscole e minuscole comprese.
- `$not_in` e `$has_none` corrispondono anche ai record in cui il campo è vuoto.
- Un collegamento di un campo record a un record eliminato conta come nessun collegamento.

### Limiti dei filtri

Un filtro contiene al massimo 20 condizioni, contando ogni operatore a qualsiasi profondità. Annida `$and`, `$or` e `$not` al massimo su 3 livelli e le relazioni al massimo su 2 livelli. Un elenco contiene al massimo 100 valori.

### Esempi

Opportunità di almeno 10.000 che si trovano in Proposal/Price Quote o Negotiation/Review. La condizione fuori da `$or` si combina con esso in AND.

```json
{
  "custom_attributes": {"amount": {"$gte": 10000}},
  "$or": [
    {"custom_attributes": {"stage": {"$eq": "Proposal/Price Quote"}}},
    {"custom_attributes": {"stage": {"$eq": "Negotiation/Review"}}}
  ]
}
```

Opportunità di aziende con l'interruttore `icp` attivo. `company` è una relazione, quindi il suo nodo contiene condizioni sull'azienda, compresi i suoi attributi personalizzati.

```json
{"company": {"custom_attributes": {"icp": {"$eq": true}}}}
```

Persone con un indirizzo email su un dominio. Funziona allo stesso modo per un campo link.

```json
{"custom_attributes": {"emails": {"domain": {"$in": ["canva.com"]}}}}
```

Le etichette delle fasi e i codici dei campi appartengono al tuo spazio di lavoro. Chiama `get-crm-schema-tool` per leggere i tuoi.

### Leggere il vocabolario dei filtri

`get-crm-schema-tool` restituisce `filterable_fields` per un tipo di entità. Contiene tre parti:

- Ogni campo nativo e ogni relazione per nome, con il suo `type`, gli `operators` e un `example`. Le relazioni aggiungono l'`entity` collegata. `creation_source` aggiunge i suoi `values`. Relazioni e filtri calcolati aggiungono un `operand` che indica cosa accettano.
- `types` associa a ogni tipo di attributo personalizzato presente nel tuo spazio di lavoro i suoi `operators`, la sua regola `matching`, la sua regola `partial_matching` se ne ha una, e gli eventuali `sub_fields`. Un tipo i cui valori scrivi liberamente porta anche un `example`, mentre un tipo a scelta lo porta sul campo.
- `custom_attributes` elenca ogni attributo personalizzato filtrabile per codice, con il suo `name` e il suo `type`. Un campo a scelta porta anche le sue `options` e un `example` costruito da esse.

### Errori dei filtri

Un filtro non valido restituisce un errore che indica la parte da correggere. Per esempio, un codice di attributo personalizzato sconosciuto restituisce `"stagee" is not a filterable custom attribute on opportunity. Available: amount, close_date, stage.` Un operatore senza `$` restituisce `Operators start with $. Use $eq.`

I nomi piatti del filtro precedente non esistono più. Dentro `filter`, chiavi come `search`, `created_after`, `company_id` e `assignee_ids` restituiscono un errore che indica il sostituto, per esempio `company_id was replaced. Use company (or companies) with $in.` Gli stessi nomi inviati accanto a `filter` restituiscono lo stesso errore.

{#schema-resources}
## Risorse di schema

Il server espone cinque risorse di schema che descrivono i campi di ogni entità, compresi gli attributi personalizzati configurati nel tuo spazio di lavoro, più una risorsa di riepilogo:

| URI della risorsa | Descrizione |
|---|---|
| `relaticle://schema/company` | Campi e attributi personalizzati delle aziende |
| `relaticle://schema/people` | Campi e attributi personalizzati delle persone |
| `relaticle://schema/opportunity` | Campi e attributi personalizzati delle opportunità |
| `relaticle://schema/task` | Campi e attributi personalizzati delle attività |
| `relaticle://schema/note` | Campi e attributi personalizzati delle note |
| `relaticle://summary/crm` | Conteggi dei record, pipeline per fase, opportunità aperte senza attività aperte o senza attività né note e stato delle attività |

Il supporto alle risorse varia da un client MCP all'altro. Usa `get-crm-schema-tool` prima di scrivere un attributo personalizzato quando il tuo client non espone le risorse in automatico.

## Prompt CRM Overview

Il server include un prompt integrato, `crm-overview-prompt`. Dà all'agente un'istantanea dello spazio di lavoro: i conteggi dei record per ogni entità e le aziende e le persone create più di recente.

## Prompt di esempio

Una volta collegato, prova questi nel tuo assistente IA:

- "Elenca tutte le mie aziende"
- "Crea una nuova azienda chiamata Acme Corp"
- "Mostrami le persone dell'azienda X"
- "Crea un'attività per ricontattare John la prossima settimana"
- "Dammi una panoramica del mio CRM"
- "Cambia il nome dell'azienda X in Y"
- "Elimina l'attività con ID abc-123"

## Risoluzione dei problemi

### Errore Unauthorized o 401

Il token è errato, scaduto o eliminato, e il server risponde `{"message":"Unauthenticated."}`. Creane uno nuovo in **Token di accesso** dal menu del tuo avatar e aggiorna il client.

### Invalid ability provided

Il token non ha l'autorizzazione richiesta dal tool, come **Eliminazione** per un tool di eliminazione. Apri **Token di accesso** dal menu del tuo avatar, fai clic su **Modifica autorizzazioni** (l'icona del lucchetto) nella riga del token e selezionala.

### Nessun dato restituito

Il server MCP limita tutti i dati allo spazio di lavoro associato al tuo token. Verifica che il token sia stato creato per lo spazio di lavoro giusto e che lo spazio di lavoro contenga dati.

### Connessione rifiutata

Verifica che il client punti a `{{ fact:mcp.url }}`.

### Attributi personalizzati non visibili

Gli attributi personalizzati sono specifici di ogni spazio di lavoro. Se non li vedi, verifica che siano configurati per il tuo spazio di lavoro in **Impostazioni > Attributi personalizzati**. Poi chiama `get-crm-schema-tool` per il tipo di entità.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Richieste ai tool | {{ fact:mcp.limits }} al minuto per ogni utente autenticato. Su Relaticle Cloud, i piani con limiti API più alti lo aumentano dello stesso fattore |
| Endpoint di accesso OAuth | 20 al minuto per indirizzo IP |
| Record per pagina | 25, e 15 quando `per_page` è omesso |
| Dimensione del filtro | 20 condizioni, 3 livelli di logica, 2 livelli di relazioni e 100 valori in un elenco |
| Attributo di collegamento a record | {{ fact:links.max_ids }} ID di record in un valore |
| Destinatari email | {{ fact:mcp.email_max_recipients }} in totale tra A, CC e CCN |
| Email dell'assistente in partenza | {{ fact:mcp.email_max_due }} per utente nelle prossime 24 ore |
| Caricamenti in sospeso | Eliminati dopo 24 ore se nessun record li assegna |
| Riunioni | Non esposte |
