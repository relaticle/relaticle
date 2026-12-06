---
title: Agregar Relaticle a Claude Code
description: Agregue el MCP server de Relaticle a Claude Code con un comando e inicie sesión en la pantalla de consentimiento o envíe un token de acceso personal.
order: 2
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: 0aa9762697e3
---

Ejecute `claude mcp add relaticle --transport http {{ fact:mcp.url }}` y luego `claude mcp login relaticle` para iniciar sesión en la pantalla de consentimiento de Relaticle y elegir un espacio de trabajo. Para omitir el navegador, pase un token de acceso personal en un encabezado `Authorization` al agregar el servidor.

## Iniciar sesión en la pantalla de consentimiento

::::steps
1. Agregue el servidor:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com
   ```

   `claude mcp list` ahora muestra `relaticle` con `Needs authentication`.
2. Inicie sesión:

   ```bash
   claude mcp login relaticle
   ```

   Su navegador abre la pantalla de consentimiento de Relaticle, **Autorizar a Claude Code (relaticle)**.
3. Elija el espacio de trabajo y haga clic en **Autorizar**. La terminal muestra `Authenticated with "relaticle".`
::::

También puede iniciar sesión desde `/mcp` dentro de una sesión de Claude Code. Claude Code guarda el inicio de sesión por su cuenta, así que su configuración solo contiene la URL del servidor. En un equipo sin navegador, como por SSH, `claude mcp login relaticle` muestra la dirección de inicio de sesión en su lugar, y `--no-browser` lo fuerza. Abra la dirección en su equipo local y luego pegue en la consola la URL de redirección completa de la barra de direcciones de su navegador. Ese paso necesita una terminal interactiva, así que conéctese con `ssh -t`.

## Usar un token de acceso personal

::::steps
1. Cree un token para el espacio de trabajo, como describe [Crear un token de acceso personal](/es/developers/mcp#crear-un-token-de-acceso-personal), con los permisos que necesita el agente.
2. Guárdelo en una variable de entorno, por ejemplo en el perfil de su shell:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Agregue el servidor con un encabezado que lea la variable. Las comillas simples dejan `${RELATICLE_TOKEN}` tal como está, así que Claude Code lee el token cada vez que se conecta:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com \
     --header 'Authorization: Bearer ${RELATICLE_TOKEN}'
   ```

4. Ejecute `claude mcp list`. Muestra `relaticle: {{ fact:mcp.url }} (HTTP) - ✔ Connected`.
::::

Cuando la variable no está definida, `claude mcp list` advierte `Missing environment variables: RELATICLE_TOKEN`. Cuando el token es incorrecto o venció, muestra `Server rejected the configured Authorization header (HTTP 401)`. Con un encabezado definido, Claude Code no recurre a la pantalla de consentimiento.

## Elegir dónde se guarda el servidor

| Alcance | Opción | Se carga en | Se guarda en |
|---|---|---|---|
| Local | ninguna, la predeterminada | Este proyecto, solo para usted | `~/.claude.json` |
| Project | `--scope project` | Este proyecto, para todos los que lo clonen | `.mcp.json` en la raíz del repositorio |
| User | `--scope user` | Todos sus proyectos | `~/.claude.json` |

Un servidor en `.mcp.json` espera como `Pending approval` hasta que cada persona lo apruebe en una sesión de Claude Code. Mantenga el token en la variable de entorno, nunca en el archivo: un token escrito en el encabezado se guarda en texto plano.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por inicio de sesión o token. Para llegar a un segundo espacio de trabajo, agregue el servidor otra vez con otro nombre y un token para ese espacio de trabajo |
| Revisión antes de escribir | Ninguna en Relaticle. Los cambios se aplican en cuanto Claude Code llama a una herramienta |
| Permisos del token | Una herramienta para la que el token no tiene permiso devuelve `Invalid ability provided.` |
| Solicitudes | {{ fact:mcp.limits }} solicitudes de herramientas MCP por minuto por usuario |
| Instalaciones autoalojadas | Use la URL de su instalación, como `https://crm.example.com/mcp` |
