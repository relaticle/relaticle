---
title: Siga una oportunidad por el pipeline
description: Una oportunidad es una venta en curso. Créela con Crear oportunidad y arrastre su tarjeta por el tablero Pipeline a medida que la venta avanza.
order: 3
updated: "2026-12-04"
related: [help/getting-started/add-your-first-person, help/records/opportunity-records, help/custom-attributes/edit-the-options-in-a-select-field]
source: e61d1c2c04d8
---

Una oportunidad es una venta en curso y aparece como una tarjeta en la columna de su etapa en el tablero **Pipeline**, dentro de **Oportunidades**. Cuando la venta avanza, arrastre la tarjeta a la columna siguiente, y la nueva etapa se guarda al soltarla.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Haga clic en **Oportunidades** en la barra lateral. La página se abre en **Pipeline**, el tablero.
2. Haga clic en **Crear oportunidad**.
3. Escriba un nombre en **Nombre**. Elija una **Empresa** y una **Persona de contacto**, y complete **Monto** y **Fecha de cierre** si los conoce. **Etapa** empieza en la primera etapa.
4. Haga clic en **Crear**. La tarjeta aparece en la columna de su etapa.
5. Cuando la venta avance, arrastre la tarjeta a la columna siguiente. Cada columna muestra cuántas tarjetas tiene.
::::

![El tablero Pipeline con oportunidades de Airbnb, Stripe, Notion, Linear, Apple y Vercel en las columnas Prospecting, Qualification y Needs Analysis](/help-assets/getting-started/track-a-deal-through-the-pipeline-1.png)

## Cambie la etapa desde el registro

Abra la oportunidad, haga clic en **Editar**, elija una nueva **Etapa** y haga clic en **Guardar cambios**. La **Actividad** del registro muestra quién cambió la etapa y cuándo, sin importar dónde se hizo el cambio.

## Organice el tablero

Haga clic en **Configuración de la vista** arriba del tablero. En **Columnas visibles**, desactive una etapa para ocultar su columna, o active **Mostrar Sin Etapa** para agregar una columna con las oportunidades sin etapa. **Agrupado por** arma las columnas a partir de otro atributo de selección única en lugar de **Etapa**.

## Cambie el nombre de las etapas o agregue otras

**Etapa** es un atributo de selección, así que sus opciones son las etapas. Haga clic en el nombre de su espacio de trabajo arriba en la barra lateral, luego en **Configuración del espacio de trabajo**, **Atributos personalizados** y **Oportunidades**, y elija **Editar** en el menú de la fila **Etapa**. Allí puede cambiar el nombre, el color o el orden de las etapas, o agregar otras, como explica [Editar las opciones de un atributo de selección](/es/help/custom-attributes/edit-the-options-in-a-select-field).

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Obligatorio | Solo **Nombre** |
| Etapas iniciales | Prospección, Calificación, Análisis de necesidades, Propuesta de valor, Id. de decisores, Análisis de percepción, Propuesta/Cotización, Negociación/Revisión, Cerrada ganada y Cerrada perdida. Un espacio de trabajo configurado para éxito del cliente, reclutamiento, recaudación de fondos o inversión empieza con etapas para ese trabajo |
| Etapa | Una etapa por oportunidad |
| Eliminar **Etapa** | **Etapa** es un atributo de **Sistema**, así que puede editarlo pero no eliminarlo |
