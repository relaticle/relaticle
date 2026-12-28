---
title: Encuentre todo con búsqueda y filtros
description: Pulse / para buscar registros por nombre, correo, dominio o texto, y ⌘K para las acciones rápidas. Use Filtrar sobre una lista para acotarla.
order: 7
updated: "2026-12-26"
related: [help/getting-started/use-custom-attributes, help/records/export-your-data, help/getting-started/import-your-existing-data]
source: de4cd5d610ec
---

Pulse `/` para encontrar cualquier registro por su nombre, correo, dominio, teléfono o texto. Pulse **⌘K** (**Ctrl K** en Windows y Linux) o haga clic en **Buscar** en la barra lateral para ejecutar una acción rápida o encontrar un registro.

::::steps
1. Pulse `/`.
2. Escriba un nombre, un correo, un dominio o cualquier texto del registro. El mejor resultado aparece primero.
3. Recorra los resultados con las flechas o haga clic en uno. El panel de la derecha muestra los atributos del registro resaltado.
4. Pulse **Intro** o haga clic en el registro resaltado para abrirlo, o **⌘Intro** (**Ctrl Intro**) para abrirlo en una pestaña nueva.
::::

![La ventana de búsqueda con linear escrito. Linear aparece primero, seguido de una oportunidad, una tarea y una persona de Linear. El panel de la derecha muestra los atributos de la empresa](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

Si nada encaja, elija **Crear** al final de la lista. Elija un tipo y su formulario se abre con su texto como nombre.

En un teléfono, la búsqueda es una página propia. Agrupa los resultados por tipo de registro.

## Acciones rápidas

Pulse **⌘K** en cualquier página. La ventana muestra lo que puede crear, las páginas a las que puede ir y la ayuda. Escriba para acotar la lista. Los registros que coinciden aparecen debajo de las acciones. Si ningún registro coincide, puede crear uno con su texto. Con un buzón conectado, sus próximas reuniones y las más recientes aparecen primero.

En una lista, la ventana también ofrece acciones para la vista abierta. Puede crear una vista, agregar una columna, enviar un correo a las filas seleccionadas o guardar una vista en sus favoritos.

| Tecla | Qué hace |
|---|---|
| `/` | Buscar registros |
| **⌘K** | Abrir las acciones rápidas. Con un registro resaltado, abre sus acciones, como **Copiar dominio** o **Crear tarea** |
| `T` | Crear una tarea |
| `N` | Crear una nota. Elija el registro del que trata, o **Crear sin registro** |
| **Tab** | Abrir un chat nuevo con Rela, el asistente de IA integrado, con su texto en el cuadro de mensaje |
| **Escape** | Volver un paso y luego cerrar la ventana |

Las teclas de una sola letra y `/` no hacen nada mientras escribe en un campo o tiene un formulario abierto.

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
| Qué lee la búsqueda | Nombres, títulos, correos, dominios, teléfonos, ID de registro y atributos de texto, incluido el texto de notas y tareas. Muestra hasta 20 registros y omite los atributos cifrados y los desactivados |
| Atributos que no se pueden filtrar | Los atributos de Texto largo, Editor de texto enriquecido y Selector de color, los cifrados antiguos y los desactivados. Una columna oculta se puede filtrar igual |
| Combinar filtros | Los chips se combinan con Y. Para O y NO, use el objeto `filter` que aceptan la API REST, el MCP server y Rela, el asistente de IA integrado. [Llamar a herramientas MCP y filtrar registros](/es/developers/mcp/reference) describe la sintaxis |
| Vistas | Una vista es solo suya. Su equipo conserva las suyas |
