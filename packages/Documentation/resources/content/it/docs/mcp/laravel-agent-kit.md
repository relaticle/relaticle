---
title: Creare un agente CRM con Laravel Agent Kit
description: Crea con Laravel Agent Kit un agente di vendita per Slack o Telegram che legge Relaticle tramite il server MCP e chiede prima di ogni modifica.
order: 6
updated: "2026-12-06"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/any-mcp-client]
source: 57ccb58c2772
---

Crea un'app [Laravel Agent Kit](https://laravel.com/php/docs/agent-kit), collega il suo client MCP a Relaticle con un token di accesso personale e chiama `requireApproval()` su ogni tool di scrittura. L'agente risponde allora dai tuoi record di Relaticle in Slack, Telegram o nel terminale, e ti chiede conferma prima di modificare un record.

Aggiungi tre cose a una nuova applicazione Agent Kit: un client Relaticle, una classe agente e un bot.

## Cosa ti serve

- PHP 8.4 o superiore e Composer, richiesti da Agent Kit
- Una chiave API di un provider IA. Agent Kit usa OpenAI per impostazione predefinita
- Uno spazio di lavoro Relaticle in cui il tuo ruolo può creare e aggiornare record

---

## Creare l'applicazione

Crea l'applicazione con Composer:

```bash
composer create-project laravel/agent-kit sales-agent
```

Poi aggiungi la chiave del provider a `.env`:

```ini
OPENAI_API_KEY=sk-your-key
```

---

## Creare un token di accesso

L'agente accede a Relaticle con un token di accesso personale. Un token raggiunge un solo spazio di lavoro, quindi crealo per lo spazio di lavoro in cui l'agente deve lavorare, come descritto in [Creare un token](/it/developers/rest-api/authentication#crea-un-token). In **Autorizzazioni**, seleziona **Lettura**, **Creazione** e **Aggiornamento**, e lascia disattivate **Eliminazione** e le autorizzazioni email.

Un nuovo token ha selezionata solo **Lettura**. Un agente con un token di sola lettura può comunque rispondere alle domande. Ogni scrittura che tenta restituisce `Invalid ability provided.`

L'agente lavora come il membro che ha creato il token, con il ruolo di quel membro.

Aggiungi il token a `.env`:

```ini
MCP_RELATICLE_TOKEN=your-token
```

---

## Aggiungere il client Relaticle

`config/mcp.php` elenca i server MCP che la tua applicazione può chiamare. Aggiungi Relaticle al suo array `clients`:

```php
'relaticle' => [
    'url' => env('MCP_RELATICLE_URL', 'https://mcp.relaticle.com'),
    'token' => env('MCP_RELATICLE_TOKEN'),
    'tools' => [
        'except' => [
            'delete-company-tool',
            'delete-people-tool',
            'delete-opportunity-tool',
            'delete-task-tool',
            'delete-note-tool',
        ],
    ],
],
```

L'elenco `except` tiene i tool di eliminazione lontani dall'agente, qualunque cosa consenta il token.

Un'installazione self-hosted espone il suo server MCP su `/mcp` del proprio dominio. Punta lì il client in `.env`:

```ini
MCP_RELATICLE_URL=https://crm.example.com/mcp
```

---

## Scrivere l'agente

Crea `app/Ai/Agents/SalesAssistant.php`:

```php
<?php

namespace App\Ai\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Tools\McpTool;
use Laravel\Mcp\Client\Primitives\Tool as RemoteTool;
use Laravel\Mcp\Facades\Mcp;
use Stringable;

class SalesAssistant implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return <<<'MD'
        You work in this team's chat as its sales assistant. The team's CRM is Relaticle. You read it and change it only through the Relaticle tools.

        - Answer questions about companies, people, opportunities, tasks and notes from tool results. When a search finds nothing, say so.
        - Before you create a record, search for it. When one matches, update it.
        - Every tool that changes the CRM shows the person an approval card with the values you send. Call the tool directly. The card is the confirmation, so a question in text first makes the person confirm twice.
        - Use Relaticle's names for records: company, person, opportunity, task, note.
        - Keep replies short enough to read in a chat thread. Link each record you mention with the `url` from its tool result.
        MD;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return Mcp::client('relaticle')->tools()
            ->map(function (RemoteTool $tool): McpTool {
                $readsOnly = ($tool->annotations['readOnlyHint'] ?? false) === true;

                return $readsOnly ? new McpTool($tool) : (new McpTool($tool))->requireApproval();
            })
            ->values()
            ->all();
    }
}
```

Due righe di questa classe decidono quanto è sicuro l'agente.

Relaticle contrassegna con `readOnlyHint` ogni tool che si limita a leggere. Il metodo `tools` esegue subito quei tool e chiama `requireApproval()` su tutti gli altri. Relaticle applica una scrittura da un client MCP appena arriva, quindi il passaggio di approvazione sta nella tua applicazione.

`RemembersConversations` salva ogni conversazione. Agent Kit ne ha bisogno per mettere in pausa un turno in attesa dell'approvazione e riprenderlo dopo la risposta.

---

## Registrare il bot

Un bot collega un agente alle piattaforme di chat. Registrane uno in `routes/bot.php`:

```php
use App\Ai\Agents\SalesAssistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('sales', SalesAssistant::class)
    ->connections([
        // 'slack', 'telegram',
    ]);
```

Ogni bot risponde anche nel terminale, così puoi provarlo prima di collegare una piattaforma.

---

## Parlare con l'agente

Avvia una chat nel terminale:

```bash
php artisan converse:chat sales
```

Prima fai una domanda:

```text
Which companies do we have in the CRM?
```

Il terminale stampa ogni chiamata ai tool, poi la risposta con un link a ogni record.

Ora chiedi una modifica:

```text
Add Northwind Traders as a company.
```

L'agente cerca l'azienda. Se non ne trova nessuna, chiede di crearne una:

```text
Approval required
Tool  mcp_tools_create-company-tool
name  Northwind Traders
1 Approve
2 Reject
```

Rispondi `approve` e l'azienda compare in Relaticle, con la risposta dell'agente che rimanda a essa. Rispondi `reject` e Relaticle non riceve nulla.

---

## Collegare Slack o Telegram

Aggiungi la connessione al bot in `routes/bot.php`, poi esegui il comando di configurazione corrispondente:

```bash
php artisan converse:setup slack
```

La [guida di Agent Kit](https://laravel.com/php/docs/agent-kit) tratta la Slack App, il queue worker e il deploy. La sezione [tool approvals](https://laravel.com/php/docs/converse#tool-approvals) di Converse descrive il riquadro di approvazione su ogni piattaforma e chi può rispondere.

---

## Risoluzione dei problemi

### Invalid ability provided

Il token non ha l'autorizzazione richiesta dal tool. Apri **Token di accesso** dal menu del tuo avatar, fai clic su **Modifica autorizzazioni** (l'icona del lucchetto) nella riga del token e seleziona **Creazione** e **Aggiornamento**.

### Errore Unauthorized o 401

Il token è errato o scaduto. Creane uno nuovo e imposta di nuovo `MCP_RELATICLE_TOKEN`.

---

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | L'unico spazio di lavoro per cui è stato creato il token |
| Revisione prima della scrittura | Avviene nella tua applicazione. Relaticle applica una scrittura da un client MCP appena arriva |
| Eliminazioni | Bloccate dall'elenco `except`, qualunque cosa consenta il token |
| Richieste | {{ fact:mcp.limits }} richieste ai tool MCP al minuto per ogni utente |
| Accesso | Solo token. L'accesso OAuth di Relaticle accetta un elenco fisso di indirizzi di ritorno, quindi un'applicazione sul proprio dominio si collega con un token |

Il [riferimento](/it/developers/mcp/reference) elenca ogni tool che l'agente può chiamare e il linguaggio dei filtri dei tool di elenco.
