<?php

declare(strict_types=1);

return [
    'continue_with_assistant' => 'Continuer avec :name',
    'unresolved_values_warning' => '{1} :count ligne contient une valeur invalide ou sans correspondance qui restera vide lors de l\'importation. Revenez à Vérifier pour la corriger.|[2,*] :count lignes contiennent des valeurs invalides ou sans correspondance qui resteront vides lors de l\'importation. Revenez à Vérifier pour les corriger.',
    'unmatched' => 'Sans correspondance',
    'start_import_warning_description' => '{1} :count ligne contient encore une valeur invalide ou sans correspondance qui restera vide lors de l\'importation. Voulez-vous continuer ?|[2,*] :count lignes contiennent encore des valeurs invalides ou sans correspondance qui resteront vides lors de l\'importation. Voulez-vous continuer ?',
    'no_match_field_warning' => 'Aucune colonne de correspondance unique n\'est associée. Chaque ligne créera un nouvel enregistrement, donc réimporter le même fichier créera des doublons.',
    'timestamp_timezone' => 'Les horodatages sans fuseau utilisent :timezone',
    'failed' => 'L’import a échoué',
    'failed_description' => 'Cet import s’est arrêté avant la fin. Les lignes comptées ici sont enregistrées.',
];
