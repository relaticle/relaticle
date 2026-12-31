<?php

declare(strict_types=1);

return [
    'continue_with_assistant' => 'Continuar con :name',
    'unresolved_values_warning' => '{1} :count fila tiene un valor no válido o sin coincidencia que quedará en blanco durante la importación. Vuelve a Revisar para corregirlo.|[2,*] :count filas tienen valores no válidos o sin coincidencia que quedarán en blanco durante la importación. Vuelve a Revisar para corregirlos.',
    'unmatched' => 'Sin coincidencia',
    'start_import_warning_description' => '{1} :count fila aún tiene un valor no válido o sin coincidencia que quedará en blanco durante la importación. ¿Quieres continuar?|[2,*] :count filas aún tienen valores no válidos o sin coincidencia que quedarán en blanco durante la importación. ¿Quieres continuar?',
    'no_match_field_warning' => 'No hay ninguna columna de coincidencia única asignada. Cada fila creará un registro nuevo, por lo que volver a importar el mismo archivo creará duplicados.',
    'timestamp_timezone' => 'Las marcas de tiempo sin zona horaria usan :timezone',
    'failed' => 'La importación falló',
    'failed_description' => 'Esta importación se detuvo antes de terminar. Las filas contadas aquí están guardadas.',
];
