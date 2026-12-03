<?php

declare(strict_types=1);

return [
    'title' => 'Boîte d\'envoi',
    'columns' => [
        'recipients' => 'Destinataires',
        'scheduled_for' => 'Programmé pour',
        'type' => 'Type',
        'subject' => 'Objet',
        'status' => 'Statut',
        'last_error' => 'Dernière erreur',
    ],
    'priorities' => [
        'priority' => 'E-mail unique',
        'bulk' => 'Envoi en masse',
    ],
    'batch_statuses' => [
        'queued' => 'En file d\'attente',
        'sending' => 'Envoi en cours',
        'completed' => 'Terminé',
        'partial_failure' => 'Échec partiel',
    ],
    'filters' => [
        'status' => 'Statut',
        'status_indicator' => 'Statut : :status',
    ],
    'tabs' => [
        'queued' => 'En file d\'attente',
        'scheduled' => 'Programmés',
        'sending' => 'Envoi en cours',
        'failed' => 'Échoués',
        'sent' => 'Envoyés ces dernières 24 heures',
        'aria' => 'Statut de la boîte d\'envoi',
    ],
    'actions' => [
        'reschedule_field' => 'Envoyer le',
        'bulk_cancel' => 'Annuler la sélection',
        'cancel' => 'Annuler',
        'reschedule' => 'Reprogrammer',
        'retry' => 'Réessayer',
    ],
    'notifications' => [
        'cancelled' => 'Annulé',
        'rescheduled' => 'Reprogrammé',
        'retry_queued' => 'Nouvelle tentative en file d\'attente',
        'bulk_cancelled' => '{1}1 e-mail annulé|[2,*]:count e-mails annulés',
        'bulk_cancelled_with_skipped' => ':cancelled annulés, :skipped ignorés car déjà en cours d\'envoi',
    ],
    'empty' => [
        'queued' => [
            'heading' => 'Rien en file d\'attente',
            'description' => 'Les e-mails que vous envoyez attendent ici un instant avant de partir.',
        ],
        'scheduled' => [
            'heading' => 'Aucun e-mail programmé',
            'description' => 'Les e-mails que vous programmez pour plus tard attendent ici jusqu\'à leur heure d\'envoi.',
        ],
        'sending' => [
            'heading' => 'Aucun envoi en cours',
            'description' => 'Les e-mails apparaissent ici pendant que votre boîte mail les distribue.',
        ],
        'sent' => [
            'heading' => 'Rien d\'envoyé ces dernières 24 heures',
            'description' => 'Les e-mails que vous envoyez restent ici un jour après leur départ.',
        ],
    ],
];
