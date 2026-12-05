---
title: Crear un agente de CRM con Laravel Agent Kit
description: Cree con Laravel Agent Kit un agente de ventas para Slack o Telegram que lee Relaticle a través del MCP server y pide aprobación antes de cada cambio.
order: 6
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/any-mcp-client]
source: a17e645eb6cc
---

Cree una aplicación con [Laravel Agent Kit](https://laravel.com/php/docs/agent-kit), conecte su cliente MCP a Relaticle con un token de acceso personal y llame a `requireApproval()` en cada herramienta que escribe. El agente responde entonces sus preguntas a partir de sus registros de Relaticle en Slack, Telegram o su terminal, y le pregunta antes de cambiar un registro.

Usted agrega tres cosas a una aplicación nueva de Agent Kit: un cliente de Relaticle, una clase de agente y un bot.

---

## Qué necesita

- PHP 8.4 o superior y Composer, que Agent Kit requiere
- Una clave de API de un proveedor de IA. Agent Kit usa OpenAI de forma predeterminada
- Un espacio de trabajo de Relaticle donde su rol pueda crear y actualizar registros

---

## Crear la aplicación

Cree la aplicación con Composer:

```bash
composer create-project laravel/agent-kit sales-agent
```

Luego agregue la clave de su proveedor a `.env`:

```ini
OPENAI_API_KEY=sk-your-key
```

---

## Crear un token de acceso

El agente inicia sesión en Relaticle con un token de acceso personal. Un token llega a un espacio de trabajo, así que créelo para el espacio donde debe trabajar el agente.

::::steps
1. En Relaticle, abra **Tokens de acceso** desde el menú de su avatar.
2. En **Crear token de acceso**, escriba un **Nombre del token** y elija el **Espacio de trabajo**.
3. En **Permisos**, marque **Leer**, **Crear** y **Actualizar**. Deje sin marcar **Eliminar** y los permisos de correo.
4. Haga clic en **Crear** y copie el token de la ventana **Token de acceso**. Relaticle lo muestra una sola vez.
::::

Un token nuevo solo tiene marcado **Leer**. Un agente con un token de solo lectura todavía puede responder preguntas. Cada escritura que intenta devuelve `Invalid ability provided.`

El agente trabaja como el miembro que creó el token, con el rol de ese miembro. El token vence según el **Vencimiento** que elija, **180 días** de forma predeterminada.

Agregue el token a `.env`:

```ini
MCP_RELATICLE_TOKEN=your-token
```

---

## Agregar el cliente de Relaticle

`config/mcp.php` enumera los servidores MCP que su aplicación puede llamar. Agregue Relaticle a su arreglo `clients`:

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

La lista `except` mantiene las herramientas de eliminación lejos del agente, permita lo que permita el token.

Una instalación autoalojada sirve su MCP server en `/mcp`, en su propio dominio. Apunte el cliente allí en `.env`:

```ini
MCP_RELATICLE_URL=https://crm.example.com/mcp
```

---

## Escribir el agente

Cree `app/Ai/Agents/SalesAssistant.php`:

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

Dos líneas de esta clase deciden qué tan seguro es el agente.

Relaticle marca con `readOnlyHint` cada herramienta que solo lee. El método `tools` ejecuta esas herramientas de inmediato y llama a `requireApproval()` en todas las demás. Relaticle aplica una escritura de un cliente MCP en cuanto llega, así que el paso de aprobación vive en su aplicación.

`RemembersConversations` guarda cada conversación. Agent Kit lo necesita para pausar un turno hasta la aprobación y reanudarlo después de la respuesta.

---

## Registrar el bot

Un bot conecta un agente con plataformas de chat. Registre uno en `routes/bot.php`:

```php
use App\Ai\Agents\SalesAssistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('sales', SalesAssistant::class)
    ->connections([
        // 'slack', 'telegram',
    ]);
```

Todo bot responde también en su terminal, así que puede probarlo antes de conectar una plataforma.

---

## Hablar con el agente

Inicie un chat en su terminal:

```bash
php artisan converse:chat sales
```

Primero haga una pregunta:

```text
Which companies do we have in the CRM?
```

La terminal muestra cada llamada a una herramienta y luego la respuesta, con un enlace a cada registro.

Ahora pida un cambio:

```text
Add Northwind Traders as a company.
```

El agente busca la empresa. Si no encuentra ninguna, pide crear una:

```text
Approval required
Tool  mcp_tools_create-company-tool
name  Northwind Traders
1 Approve
2 Reject
```

Responda `approve` y la empresa aparece en Relaticle, con un enlace en la respuesta del agente. Responda `reject` y Relaticle no recibe nada.

---

## Conectar Slack o Telegram

Agregue la conexión al bot en `routes/bot.php` y luego ejecute el comando de configuración correspondiente:

```bash
php artisan converse:setup slack
```

La [guía de Agent Kit](https://laravel.com/php/docs/agent-kit) cubre la Slack App, el queue worker y el despliegue. La sección [tool approvals](https://laravel.com/php/docs/converse#tool-approvals) de Converse describe la tarjeta de aprobación en cada plataforma y quién puede responderla.

---

## Solución de problemas

### Invalid ability provided

Al token le falta el permiso que la herramienta necesita. Abra **Tokens de acceso** desde el menú de su avatar, haga clic en **Editar permisos** (el icono del candado) en la fila del token y marque **Crear** y **Actualizar**.

### Error Unauthorized o 401

El token es incorrecto o venció. Cree uno nuevo y vuelva a definir `MCP_RELATICLE_TOKEN`.

---

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | El único espacio de trabajo para el que se creó el token |
| Revisión antes de escribir | Ocurre en su aplicación. Relaticle aplica una escritura de un cliente MCP en cuanto llega |
| Eliminaciones | Bloqueadas por la lista `except`, permita lo que permita el token |
| Solicitudes | {{ fact:mcp.limits }} solicitudes de herramientas MCP por minuto por usuario |
| Inicio de sesión | Solo con token. El inicio de sesión con OAuth de Relaticle acepta una lista fija de direcciones de retorno, así que una aplicación en su propio dominio se conecta con un token |

La [referencia](/es/developers/mcp/reference) enumera cada herramienta que el agente puede llamar y el lenguaje de filtros de las herramientas de lista.

