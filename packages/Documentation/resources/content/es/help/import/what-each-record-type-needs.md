---
title: Columnas que importa cada tipo de registro
description: Cada importación necesita una columna Nombre o Título. Las demás llenan atributos o vinculan empresas, personas, oportunidades y miembros.
order: 2
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 9849003651a1
---

Cada importación necesita una columna asignada: **Nombre** para empresas, personas y oportunidades, y **Título** para tareas y notas. Las demás columnas asignadas llenan un atributo, vinculan la fila con otro registro mediante **Buscar coincidencias por** o indican, como **ID del registro**, qué registro se actualiza.

| Tipo de registro | Columna obligatoria | Actualiza un registro encontrado por |
|---|---|---|
| Empresas | Nombre | ID del registro, dominio |
| Personas | Nombre | ID del registro, correo, teléfono |
| Oportunidades | Nombre | ID del registro |
| Tareas | Título | ID del registro |
| Notas | Título | Nunca: cada fila agrega una nota |

## Vincule una columna con registros existentes

| Tipo de registro | Vínculos que puede asignar |
|---|---|
| Empresas | **Responsable** |
| Personas | **Empresa** |
| Oportunidades | **Empresa**, **Persona de contacto** |
| Tareas | **Empresas**, **Personas**, **Oportunidades**, **Asignado** |
| Notas | **Empresas**, **Personas**, **Oportunidades** |

Un atributo personalizado de tipo Registro también es un vínculo y se asigna de la misma forma.

Una columna de vínculo se asigna sola con **ID del registro** seleccionado, lo que solo funciona si la columna contiene ID de una exportación. Si no, elija el campo que contiene su archivo:

::::steps
1. En **Asignar**, abra el atributo junto a la columna de vínculo, por ejemplo **Empresa**.
2. Señale el vínculo en la lista para abrir **Buscar coincidencias por**.
3. Elija el campo que contiene su columna: **ID del registro**, **Dominio**, **Correo electrónico**, **Teléfono** o **Nombre**.
::::

| Buscar coincidencias por | Sirve para | Cuando ningún registro coincide |
|---|---|---|
| **ID del registro** | Todos los vínculos | El valor se marca en **Revisar** y no se vincula |
| **Dominio** | Empresas | Se agrega y vincula una empresa con ese dominio |
| **Correo electrónico**, **Teléfono** | Personas | Se agrega y vincula una persona con ese correo o teléfono |
| **Correo electrónico** | Responsable, Asignado | El valor se marca. Solo los miembros del espacio de trabajo pueden ser responsables y asignados |
| **Nombre** | Empresas, personas | Se agrega un registro nuevo, aunque ya exista uno con ese nombre. Las filas de un archivo que lo nombran lo comparten |

## Archivos de ejemplo

Estos archivos se importaron así, cada uno con sus vínculos en **Dominio** o **Correo electrónico**. Sus nombres de columna vienen de un espacio de trabajo con nombres de atributo en inglés.

```
Name,Domain,LinkedIn,Account Owner
Ramp,ramp.com,https://www.linkedin.com/company/ramp,pro@relaticle.test
Loom,loom.com,https://www.linkedin.com/company/loom,pro@relaticle.test
```

```
Name,Email,Phone,Job Title,Company
Karim Atiyeh,karim@ramp.com,+1 212 555 0101,CTO,ramp.com
Joe Thomas,joe@loom.com,+1 415 555 0102,CEO,loom.com
```

```
Name,Company,Point of Contact,Amount,Stage,Close Date
Ramp Expense Sync,ramp.com,karim@ramp.com,24000,Qualification,2027-02-15
```

```
Title,Assignee,Company,Due Date,Priority,Status
Send Ramp the security questionnaire,pro@relaticle.test,ramp.com,2027-01-10 09:00:00,High,To do
```

```
Title,Company,Person
Notes from the Ramp discovery call,ramp.com,karim@ramp.com
```

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Tipos de registro | {{ fact:import.record_types }}, uno por archivo |
| Responsables y asignados | Solo miembros del espacio de trabajo, por correo o ID del registro. Una dirección que no pertenece a ningún miembro se marca |
| Vínculos con oportunidades | Las tareas y notas vinculan oportunidades solo por ID del registro |
| Notas | Siempre se agregan como notas nuevas, aunque haya una columna `ID` |
| Registros vinculados que agrega | Una empresa agregada por **Dominio** o una persona agregada por **Correo electrónico** o **Teléfono** lleva ese valor como nombre y nada más. Para evitarlo, importe primero las empresas y las personas |
