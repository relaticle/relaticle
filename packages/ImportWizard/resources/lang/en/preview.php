<?php

declare(strict_types=1);

return [
    'continue_with_assistant' => 'Continue with :name',
    'unresolved_values_warning' => '{1} :count row has an invalid or unmatched value that will be left blank during import. Go back to Review to fix it.|[2,*] :count rows have invalid or unmatched values that will be left blank during import. Go back to Review to fix them.',
    'unmatched' => 'Unmatched',
    'start_import_warning_description' => '{1} :count row still has an invalid or unmatched value that will be left blank during import. Do you want to continue?|[2,*] :count rows still have invalid or unmatched values that will be left blank during import. Do you want to continue?',
    'no_match_field_warning' => 'No unique matching column is mapped. Every row will create a new record, so re-importing the same file will create duplicates.',
    'timestamp_timezone' => 'Timestamps without an offset use :timezone',
    'failed' => 'Import failed',
    'failed_description' => 'This import stopped before the end. The rows counted here are saved.',
];
