---
title: Encuentre todo con búsqueda y filtros
description: Pulse ⌘K para buscar cualquier registro por su nombre o título, o use Filtrar sobre una lista para acotarla por un atributo. Una vista guarda sus filtros.
order: 7
updated: "2026-12-04"
related: [help/getting-started/use-custom-fields, help/records/export-your-data, help/getting-started/import-your-existing-data]
source: 2417025dced0
---

Pulse **⌘K** (**Ctrl K** en Windows y Linux) o haga clic en **Buscar** en la barra lateral para encontrar cualquier registro por su nombre o título. Para acotar una lista, haga clic en **Filtrar** sobre ella y elija un atributo y una condición.

::::steps
1. Pulse **⌘K** o haga clic en **Buscar** en la barra lateral.
2. Escriba cualquier parte de un nombre. Los resultados aparecen agrupados por tipo de registro, como **Empresas**, **Personas** y **Oportunidades**.
3. Haga clic en un resultado para abrirlo.
::::

![La búsqueda de la barra lateral con Lin escrito y resultados agrupados en Companies (Linear, Duolingo), Opportunities (Linear Enterprise Rollout, Stripe Billing Migration) y People (Ingrid Lindqvist)](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

## Filtre una lista

::::steps
1. Abra una lista, como **Oportunidades**, y haga clic en **Filtrar** en la fila de arriba. Cuando ya hay un filtro, el botón muestra **+**.
2. Elija un atributo. Escriba para acotar la lista de atributos.
3. Elija una condición, como **es cualquiera de**, **en menos de** o **mayor que**.
4. Escriba o elija un valor. La lista se actualiza cuando el filtro está completo.
::::

![La fila de filtros sobre la lista Opportunities con tres chips: Stage is any of Qualification, Proposal/Price Quote, Close Date in the next 60 days y Amount greater than $16,000.00](/help-assets/getting-started/find-anything-with-search-and-filters-2.png)

Cada filtro aparece como un chip. Haga clic en su atributo, su condición o su valor para cambiarlo, o haga clic en **⋮** en el chip y luego en **Quitar filtro**. Un registro debe cumplir todos los chips para seguir en la lista. Si los filtros ocultan todos los registros, haga clic en **Borrar filtros**.

Las listas **Empresas**, **Personas**, **Oportunidades** y **Tareas** y la vista **Lista completa de notas** no tienen cuadro de búsqueda. Para encontrar en ellas un registro por su nombre, filtre **Nombre** (**Título** en tareas y notas) con **contiene**. La vista **Tarjetas** de las notas y las pestañas **Personas**, **Tareas** y **Notas** de un registro sí tienen un cuadro **Buscar**.

## Fechas que se mantienen relativas

Elija **hace menos de**, **en menos de** o **cae** para filtrar por un período, como los próximos 60 días o este mes, en días, semanas, meses, trimestres o años. Una vista guardada mantiene el período relativo, así que avanza con el calendario. **Hoy** funciona igual.

Un atributo que contiene miembros lo muestra a usted primero, con su nombre seguido de **(yo)**.

## Registros eliminados

**Registros eliminados** aparece al final de la lista de atributos. Su chip muestra los registros eliminados junto con los demás (**incluidos**) o por separado (**solo**). Haga clic en la segunda parte del chip para cambiar. Solo lo ve si tiene permiso para ver registros eliminados.

## Ordene y agrupe

Haga clic en **Ordenar** y elija la columna por la que se ordena la lista. **Agregar orden** desempata con otra columna, y puede arrastrar una fila por su asa para cambiar qué orden va primero. Cada fila alterna entre ascendente y descendente, y su X la quita.

En **Tareas**, **Agrupar** agrupa la lista por estado o prioridad.

## Vistas guardadas

Una vista se guarda sola. Cambie un filtro, un orden, una agrupación, una columna o el nombre de una columna con una vista abierta, y la vista conserva el cambio. Para empezar otra vista a partir de lo que ve, abra el selector de vistas, como **Lista completa de oportunidades**, y elija **Crear vista nueva**.

El selector lista sus vistas, incluidas las predeterminadas: **Lista completa de empresas** y similares, además de **Pipeline** en Oportunidades, **Tablero** en Tareas y **Tarjetas** en Notas. Arrastre una fila para reordenar la lista, o use **Subir** y **Bajar** en su menú. La vista de arriba es la que abre una página cuando llega desde la barra lateral.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Qué lee la búsqueda | Solo nombres y títulos. Una dirección de correo, un dominio o el texto de una nota no encuentran nada. Filtre la lista por ese atributo |
| Atributos que no se pueden filtrar | Los atributos de Área de texto, Editor de texto enriquecido y Selector de color, los cifrados y los desactivados. Un atributo no necesita **Visible en la lista** para filtrarse |
| Combinar filtros | Los chips se combinan con Y. Para O y NO, use el objeto `filter` que aceptan la API REST, el MCP server y Rela, el asistente de IA integrado. [Llamar a herramientas MCP y filtrar registros](/es/developers/mcp/reference) describe la sintaxis |
| Vistas | Una vista es solo suya. Su equipo conserva las suyas |
