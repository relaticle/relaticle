---
title: CRM-Agent mit Laravel Agent Kit bauen
description: Bauen Sie mit Laravel Agent Kit einen Vertriebsagenten für Slack oder Telegram, der Relaticle über den MCP-Server liest und vor jeder Änderung fragt.
order: 6
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/any-mcp-client]
source: a17e645eb6cc
---

Erstellen Sie mit [Laravel Agent Kit](https://laravel.com/php/docs/agent-kit) eine Anwendung, verbinden Sie ihren MCP-Client mit einem persönlichen Zugriffstoken mit Relaticle und rufen Sie `requireApproval()` für jedes schreibende Tool auf. Der Agent beantwortet dann Ihre Fragen aus Ihren Relaticle-Einträgen in Slack, Telegram oder Ihrem Terminal und fragt Sie, bevor er einen Eintrag ändert.

Sie ergänzen eine neue Agent-Kit-Anwendung um drei Dinge: einen Relaticle-Client, eine Agent-Klasse und einen Bot.

---

## Was Sie brauchen

- PHP 8.4 oder höher und Composer, wie Agent Kit es verlangt
- Einen API-Schlüssel für einen KI-Anbieter. Agent Kit nutzt standardmäßig OpenAI
- Einen Relaticle-Arbeitsbereich, in dem Ihre Rolle Einträge erstellen und aktualisieren darf

---

## Anwendung erstellen

Erstellen Sie die Anwendung mit Composer:

```bash
composer create-project laravel/agent-kit sales-agent
```

Tragen Sie dann den Schlüssel Ihres Anbieters in `.env` ein:

```ini
OPENAI_API_KEY=sk-your-key
```

---

## Zugriffstoken erstellen

Der Agent meldet sich mit einem persönlichen Zugriffstoken bei Relaticle an. Ein Token erreicht einen Arbeitsbereich. Erstellen Sie es also für den Arbeitsbereich, in dem der Agent arbeiten soll.

::::steps
1. Öffnen Sie in Relaticle über Ihr Avatar-Menü **Zugriffstoken**.
2. Geben Sie unter **Zugriffstoken erstellen** einen **Tokennamen** ein und wählen Sie den **Arbeitsbereich**.
3. Aktivieren Sie unter **Berechtigungen** die Optionen **Lesen**, **Erstellen** und **Aktualisieren**. Lassen Sie **Löschen** und die E-Mail-Berechtigungen aus.
4. Klicken Sie auf **Erstellen** und kopieren Sie das Token aus dem Fenster **Zugriffstoken**. Relaticle zeigt es nur einmal an.
::::

Bei einem neuen Token ist nur **Lesen** aktiviert. Ein Agent mit einem reinen Lese-Token kann weiterhin Fragen beantworten. Jeder Schreibversuch liefert `Invalid ability provided.`

Der Agent arbeitet als das Mitglied, das das Token erstellt hat, mit der Rolle dieses Mitglieds. Das Token läuft nach dem gewählten **Ablauf** ab. Die Standardeinstellung ist **180 Tage**.

Tragen Sie das Token in `.env` ein:

```ini
MCP_RELATICLE_TOKEN=your-token
```

---

## Relaticle-Client hinzufügen

`config/mcp.php` führt die MCP-Server auf, die Ihre Anwendung aufrufen kann. Fügen Sie Relaticle im Array `clients` hinzu:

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

Die Liste `except` hält die Lösch-Tools vom Agenten fern, egal was das Token erlaubt.

Eine selbst gehostete Installation stellt ihren MCP-Server unter `/mcp` auf der eigenen Domain bereit. Richten Sie den Client in `.env` darauf aus:

```ini
MCP_RELATICLE_URL=https://crm.example.com/mcp
```

---

## Agenten schreiben

Erstellen Sie `app/Ai/Agents/SalesAssistant.php`:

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

Zwei Zeilen dieser Klasse entscheiden, wie sicher der Agent ist.

Relaticle kennzeichnet jedes Tool, das nur liest, mit `readOnlyHint`. Die Methode `tools` führt diese Tools sofort aus und ruft für jedes andere Tool `requireApproval()` auf. Relaticle wendet einen Schreibvorgang eines MCP-Clients an, sobald er eintrifft. Der Genehmigungsschritt liegt deshalb in Ihrer Anwendung.

`RemembersConversations` speichert jede Unterhaltung. Agent Kit braucht das, um einen Durchlauf für die Genehmigung anzuhalten und nach der Antwort fortzusetzen.

---

## Bot registrieren

Ein Bot verbindet einen Agenten mit Chat-Plattformen. Registrieren Sie einen in `routes/bot.php`:

```php
use App\Ai\Agents\SalesAssistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('sales', SalesAssistant::class)
    ->connections([
        // 'slack', 'telegram',
    ]);
```

Jeder Bot antwortet auch in Ihrem Terminal. So testen Sie ihn, bevor Sie eine Plattform verbinden.

---

## Mit dem Agenten sprechen

Starten Sie einen Chat in Ihrem Terminal:

```bash
php artisan converse:chat sales
```

Stellen Sie zuerst eine Frage:

```text
Which companies do we have in the CRM?
```

Das Terminal zeigt jeden Tool-Aufruf und danach die Antwort mit einem Link zu jedem Eintrag.

Bitten Sie nun um eine Änderung:

```text
Add Northwind Traders as a company.
```

Der Agent sucht nach dem Unternehmen. Findet er keines, bittet er darum, eines zu erstellen:

```text
Approval required
Tool  mcp_tools_create-company-tool
name  Northwind Traders
1 Approve
2 Reject
```

Antworten Sie mit `approve`, und das Unternehmen erscheint in Relaticle. Die Antwort des Agenten verlinkt darauf. Antworten Sie mit `reject`, und Relaticle erhält nichts.

---

## Slack oder Telegram verbinden

Fügen Sie die Verbindung beim Bot in `routes/bot.php` hinzu und führen Sie dann den Setup-Befehl dafür aus:

```bash
php artisan converse:setup slack
```

Der [Agent-Kit-Leitfaden](https://laravel.com/php/docs/agent-kit) behandelt die Slack-App, den Queue-Worker und das Deployment. Der Abschnitt [Tool Approvals](https://laravel.com/php/docs/converse#tool-approvals) von Converse beschreibt die Genehmigungskarte auf jeder Plattform und wer sie beantworten darf.

---

## Fehlerbehebung

### Invalid ability provided

Dem Token fehlt die Berechtigung, die das Tool braucht. Öffnen Sie **Zugriffstoken** in Ihrem Avatar-Menü, klicken Sie in der Zeile des Tokens auf **Berechtigungen bearbeiten** (das Schloss-Symbol) und aktivieren Sie **Erstellen** und **Aktualisieren**.

### Unauthorized oder Fehler 401

Das Token ist falsch oder abgelaufen. Erstellen Sie ein neues und setzen Sie `MCP_RELATICLE_TOKEN` erneut.

---

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Arbeitsbereiche | Der eine Arbeitsbereich, für den das Token erstellt wurde |
| Prüfung vor dem Schreiben | Findet in Ihrer Anwendung statt. Relaticle übernimmt einen Schreibvorgang eines MCP-Clients, sobald er ankommt |
| Löschen | Durch die `except`-Liste gesperrt, egal was das Token erlaubt |
| Anfragen | {{ fact:mcp.limits }} MCP-Tool-Anfragen pro Minute und Benutzer |
| Anmeldung | Nur per Token. Die OAuth-Anmeldung von Relaticle akzeptiert eine feste Liste von Rücksprungadressen, deshalb verbindet sich eine Anwendung auf eigener Domain mit einem Token |

Die [Referenz](/de/developers/mcp/reference) führt jedes Tool auf, das der Agent aufrufen kann, und die Filtersprache der Listen-Tools.

