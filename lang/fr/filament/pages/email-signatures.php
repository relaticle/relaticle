<?php

declare(strict_types=1);

return [
    'title' => 'Signatures',
    'subheading' => 'Ajoutez une signature pour chaque boîte mail. La signature par défaut s\'ajoute à chaque e-mail et réponse écrits depuis cette boîte.',
    'empty_heading' => 'Aucune signature',
    'default_badge' => 'Par défaut',
    'empty' => 'Aucune signature pour le moment. Sélectionnez :action pour en ajouter une.',
    'actions' => [
        'create' => 'Nouvelle signature',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
    ],
    'fields' => [
        'connected_account' => 'Boîte mail',
        'name' => 'Nom de la signature',
        'content' => 'Contenu de la signature',
        'is_default' => 'Définir par défaut pour cette boîte mail',
    ],
    'notifications' => [
        'created' => 'Signature créée.',
        'updated' => 'Signature mise à jour.',
        'deleted' => 'Signature supprimée.',
    ],
];
