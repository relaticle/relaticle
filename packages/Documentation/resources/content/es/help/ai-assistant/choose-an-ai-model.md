---
title: Elegir el modelo de IA que usa Rela
description: Elija el modelo que usa Rela desde el cuadro de mensaje o déjelo en Auto. En Relaticle Cloud, el multiplicador de créditos escala el costo de un mensaje.
order: 3
updated: "2026-12-04"
related: [help/ai-assistant/ai-credits-and-limits, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/research-a-company-with-rela]
source: cbfaf92bf3cd
---

Haga clic en **Seleccionar modelo de IA** en el cuadro de mensaje y elija un modelo, o deje **Auto**, que usa el primer modelo permitido y pasa al siguiente si un proveedor falla. En Relaticle Cloud, el multiplicador de cada modelo escala el costo de un mensaje, y los modelos **Pro** requieren el plan Pro o superior.

::::steps
1. Abra el chat con Rela, el asistente de IA integrado, en **Inicio** o con **Preguntar a Rela**.
2. Haga clic en **Seleccionar modelo de IA** junto al botón de enviar. Muestra la opción actual, **Auto** de forma predeterminada.
3. Elija un modelo de la lista. Una marca de verificación indica el que está en uso.
::::

![El selector de modelo abierto sobre el cuadro de mensaje, con Auto, Sonnet 5.5, Sonnet 5, GPT 5.5 y Opus 5.5, y después tres modelos autoalojados](/help-assets/ai-assistant/choose-an-ai-model-1.png)

## Modelos y su costo

{{ fact:chat.models }}

El multiplicador escala lo que cuesta un mensaje en créditos, como explica [Revisar sus créditos y límites de IA](/es/help/ai-assistant/ai-credits-and-limits). Auto cuesta lo mismo que el modelo que eligió. En Relaticle Cloud, **Plan mínimo** indica el primer plan que incluye cada modelo.

Un modelo que su plan no incluye muestra una insignia **Pro**, y al hacer clic en él aparece **Disponible en el plan Pro.** con un enlace **Mejorar plan**. Durante la prueba, la insignia dice **Bloqueado** hasta que el espacio de trabajo tenga un registro propio.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| A quién se aplica la elección | Solo a usted. Cada miembro elige el suyo, y el chat completo recuerda su elección en el navegador donde la hizo |
| Modelos autoalojados | Una instalación puede agregar Ollama o cualquier endpoint compatible con OpenAI. Sus modelos aparecen al final de la misma lista |
| Búsqueda web | Solo los modelos Claude y GPT pueden buscar en la web. Consulte [Investigar una empresa con Rela](/es/help/ai-assistant/research-a-company-with-rela) |
| Un proveedor que falla | Auto pasa al siguiente modelo. Un modelo que usted eligió muestra el error en su lugar |
