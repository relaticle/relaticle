---
title: Administre su perfil
description: Abra Configuración en el menú de su avatar para cambiar nombre, correo, foto, idioma, contraseña e inicio de sesión, en todos sus espacios de trabajo.
order: 4
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/tasks-and-notes/work-with-tasks]
source: '927e40852378'
---

Abra **Configuración** en el menú de su avatar para cambiar su nombre, correo electrónico, foto, zona horaria, idioma, contraseña y métodos de inicio de sesión. Esta configuración es suya y no de un espacio de trabajo, así que se aplica en cada espacio de trabajo al que usted se une.

::::steps
1. Haga clic en su avatar en la esquina superior derecha y luego en **Configuración**. Se abre la pestaña **Perfil**.
2. Cambie **Foto**, **Nombre**, **Correo electrónico**, **Zona horaria** o **Idioma**.
3. Haga clic en **Guardar**.
::::

## Información del perfil

Recorte una foto nueva en el editor, o haga clic en **Quitar foto** para volver a sus iniciales. Para un correo electrónico nuevo, usted confirma su identidad y luego se envía un enlace de verificación a la nueva dirección. El cambio se aplica cuando abre ese enlace.

**Zona horaria** decide cómo ve usted cada fecha y hora en la aplicación, y cada miembro conserva la suya. **Idioma** define el idioma de la aplicación, de sus correos y de sus notificaciones.

En la pestaña **Apariencia**, junto a **Perfil**, usted elige un **Tema** claro, oscuro o del sistema y un **Color de acento** para el navegador que está usando.

## Contraseña

En la pestaña **Seguridad**, escriba una **Contraseña nueva**, confírmela, haga clic en **Guardar** y confirme su identidad. Una cuenta que inicia sesión solo con Google o Microsoft muestra **Establecer contraseña** en el mismo lugar. Cambiar o restablecer la contraseña cierra la sesión en sus otros dispositivos. Después de restablecerla, Relaticle le envía un correo con los demás métodos de inicio de sesión de su cuenta.

## Llaves de acceso

Una llave de acceso le permite iniciar sesión con Face ID, Touch ID o el bloqueo de pantalla de su dispositivo en lugar de una contraseña. **Llaves de acceso** muestra las suyas, cuándo se agregó cada una y cuándo se usó por última vez.

**Agregar llave de acceso** confirma su identidad y luego pasa a su navegador o gestor de contraseñas, que crea la llave. Relaticle le pone el nombre del autenticador que reconoce, y **Renombrar** le permite ponerle en cambio el nombre del dispositivo. **Quitar** elimina una llave de acceso de su cuenta, pero no su último método de inicio de sesión. Antes agregue otra llave de acceso, establezca una contraseña o conecte Google o Microsoft.

La próxima vez que inicie sesión, escriba su correo electrónico y continúe, y el aviso de la llave de acceso aparece automáticamente.

## Cuentas de inicio de sesión

**Cuentas de inicio de sesión** muestra las cuentas de Google y Microsoft que abren su cuenta de Relaticle. **Agregar inicio de sesión con Google** y **Agregar inicio de sesión con Microsoft** confirman su identidad y después le dejan elegir una cuenta. Puede conectar varias, por ejemplo una cuenta de Google personal y otra de trabajo.

Cambiar su correo electrónico no cambia estas cuentas. Si su nueva dirección tiene su propia cuenta de Google, conéctela aquí antes de iniciar sesión con ella. **Desconectar** hace que una cuenta deje de iniciar su sesión, pero su última forma de iniciar sesión se mantiene. Relaticle le envía un correo cada vez que se conecta o se desconecta una cuenta.

Estas cuentas solo sirven para iniciar sesión. Para sincronizar un buzón, [conecte su cuenta de Google](/es/help/email-and-calendar/connect-your-google-account) en **Configuración del espacio de trabajo**.

Si ya no puede usar su cuenta de Google o Microsoft, escriba su correo electrónico en la página de inicio de sesión y elija **Restablecer la contraseña**.

## Confirme que es usted

Los cambios sensibles le piden confirmar su identidad con una llave de acceso, su contraseña, o con Google o Microsoft si así inicia sesión. Con una contraseña o un proveedor, también escribe un código del autenticador cuando la autenticación de dos factores está activa.

## Autenticación de dos factores

En **Autenticación de dos factores**, haga clic en **Activar**, confirme su identidad, escanee el código con su aplicación de autenticación y escriba su código de seis dígitos. Guarde sus códigos de recuperación antes de cerrar el diálogo.

Iniciar sesión con una llave de acceso cuenta como autenticación de dos factores. Mientras esté activa, iniciar sesión con una contraseña, Google o Microsoft también pide un código del autenticador, y un código de recuperación lo reemplaza si no puede usar la aplicación.

## Sesiones del navegador

**Sesiones del navegador** muestra los dispositivos y navegadores donde tiene la sesión iniciada, con su última actividad. **Cerrar las demás sesiones del navegador** cierra todas salvo la del dispositivo que está usando. Si olvidó cerrar sesión en un equipo compartido, ejecútelo desde otro dispositivo.

En una instalación autoalojada que guarda las sesiones en Redis, no puede cerrar las demás sesiones. Cada una termina tras dos horas sin actividad, la duración predeterminada de la sesión, así que cambie su contraseña para cerrar la sesión de un dispositivo de inmediato.

## Notificaciones

En la pestaña **Notificaciones**, usted activa o desactiva el resumen diario de las tareas vencidas y las que vencen hoy, y elige avisos en la aplicación o por correo para las asignaciones de tareas, las solicitudes de acceso a correos y los correos compartidos. [Cree y asigne una tarea](/es/help/tasks-and-notes/work-with-tasks) explica los avisos de tareas.

## Elimine su cuenta

Para solicitar la eliminación de su cuenta, escriba a [privacy@relaticle.com](mailto:privacy@relaticle.com) o [contáctenos](/es/contact). En una instalación autoalojada, contacte a la persona que la administra.

Cuando **Eliminar cuenta** aparece al final de **Perfil**, puede programar la eliminación usted mismo. Escriba el correo electrónico de su cuenta, confirme su identidad, y la eliminación se programa {{ fact:deletion.grace_days }} días después. Inicie sesión durante ese tiempo y elija **Conservar mi cuenta** para cancelarla.

Pasado el plazo, su cuenta se elimina para siempre, junto con cada espacio de trabajo del que es propietario y sus registros. Los registros que agregó en espacios de trabajo de otros se conservan.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombre | No puede contener un enlace web. Un dominio simple como `acme.com` se acepta |
| Correo electrónico nuevo | Se aplica solo cuando abre el enlace de verificación enviado a esa dirección |
| Último método de inicio de sesión | No se puede quitar. Antes agregue una llave de acceso, establezca una contraseña o conecte Google o Microsoft |
| **Eliminar cuenta** | Aparece solo donde la instalación lo activa. Si no, escríbanos o contáctenos |
| Espacios de trabajo con otros miembros de los que es propietario | Bloquean la eliminación de la cuenta hasta que quite a los miembros o elimine esos espacios de trabajo |
| Espacio de trabajo con un plan que factura Relaticle | Bloquea la eliminación de la cuenta hasta que terminemos el plan |
| Plazo de eliminación | {{ fact:deletion.grace_days }} días |
