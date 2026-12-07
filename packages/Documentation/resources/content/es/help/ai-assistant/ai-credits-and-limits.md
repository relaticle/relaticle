---
title: Revisar sus créditos y límites de IA
description: Cada mensaje a Rela cuesta al menos 1 crédito de la asignación mensual en Relaticle Cloud. Vea lo que incluye cada plan y cómo recargar.
order: 4
updated: "2026-12-04"
feature: Billing
related: [help/ai-assistant/choose-an-ai-model, help/workspace/billing-and-plans]
source: bfb0df27f65c
---

En Relaticle Cloud, cada mensaje a Rela, el asistente de IA integrado, cuesta al menos 1 crédito de la asignación mensual del espacio de trabajo, y más con modelos caros o cuando usa herramientas. El saldo está en la configuración del espacio de trabajo, **Facturación**, **Créditos de IA**, y la asignación se renueva mensualmente el día en que se suscribió.

:::who
Todos los miembros pueden ver el saldo. Solo el propietario del espacio de trabajo puede comprar créditos.
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo en la barra lateral para abrir su configuración y luego abra **Facturación**.
2. Lea **Créditos de IA**: los créditos disponibles, cuántos de la asignación mensual se usaron y la fecha de renovación.
3. Para recargar, haga clic en **Comprar más créditos**.
::::

## Lo que incluye cada plan

{{ fact:credits.table }}

Los créditos pertenecen a todo el espacio de trabajo, no a cada persona. Los espacios de trabajo de pago pueden comprar paquetes de créditos. Los créditos comprados se usan solo después de la asignación mensual y nunca vencen. Lo que cuesta cada plan está en [Facturación y planes](/es/help/workspace/billing-and-plans).

## Lo que cuesta un mensaje

Una respuesta cuesta el multiplicador de créditos del modelo más medio crédito por cada herramienta que usa Rela, como buscar registros o preparar una propuesta, redondeado hacia arriba. Los multiplicadores están en [Elegir el modelo de IA que usa Rela](/es/help/ai-assistant/choose-an-ai-model). Cada búsqueda web suma {{ fact:chat.web_search_credits }} créditos, como explica [Investigar una empresa con Rela](/es/help/ai-assistant/research-a-company-with-rela). El costo final se fija cuando termina la respuesta.

## Cuando se acaban los créditos

El chat muestra **Ha usado todos sus créditos de IA** con su fecha de renovación, y los mensajes nuevos esperan hasta entonces. Los espacios de trabajo de pago ven un botón **Agregar créditos** en el mismo aviso. Solo los mensajes a Rela gastan créditos: el resto del CRM sigue funcionando.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Respuesta más barata | 1 crédito |
| Renovación | Mensual, el día en que comenzó su suscripción, también en los planes anuales. La asignación de una prueba dura toda la prueba |
| Mensajes por minuto | Compartidos por el espacio de trabajo, según el plan, como muestra la tabla de arriba. Si los supera, el chat muestra **Envío demasiado rápido** y envía su mensaje por sí solo |
| Asistentes conectados | Claude, ChatGPT y otros clientes del MCP server nunca gastan créditos |
| Instalaciones autoalojadas | Sin límite de créditos. Rela funciona con su propia clave de proveedor o un modelo local, y solo se aplica un límite por minuto, que se configura como describe la [Guía de autoalojamiento](/es/developers/self-hosting) |
