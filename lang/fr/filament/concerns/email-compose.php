<?php

declare(strict_types=1);

return [
    'actions' => [
        'compose' => [
            'label' => 'Nouvel e-mail',
            'tooltip' => 'Raccourci clavier : C',
        ],
        'compose_email' => [
            'label' => 'Nouvel e-mail',
        ],
        'undo' => [
            'label' => 'Annuler',
        ],
        'cancel_send' => [
            'label' => 'Annuler l\'envoi',
        ],
    ],
    'notifications' => [
        'queued' => [
            'title' => 'E-mail en file d\'attente',
            'body' => 'Votre e-mail est en cours d\'envoi.',
        ],
        'cancelled' => [
            'title' => 'Envoi annulé. Votre brouillon est ouvert.',
        ],
        'held' => [
            'title' => ':via a mis un e-mail en file d\'attente',
            'rescheduled_title' => ':via a reprogrammé un e-mail',
            'body' => '« :subject » part à :recipients dans :minutes. Espace de travail : :workspace. Annulez-le si vous ne l\'avez pas demandé.',
            'scheduled_body' => '« :subject » part à :recipients le :date. Espace de travail : :workspace. Annulez-le si vous ne l\'avez pas demandé.',
            'sent_body' => '« :subject » a été envoyé à :recipients. Espace de travail : :workspace.',
            'cancelled_body' => '« :subject » à :recipients a été annulé et n\'a pas été envoyé. Espace de travail : :workspace.',
            'failed_body' => '« :subject » à :recipients n\'a pas pu être envoyé. Espace de travail : :workspace.',
            'sending_body' => '« :subject » est en cours d\'envoi à :recipients. Espace de travail : :workspace.',
            'waiting_body' => '« :subject » à :recipients attend d\'être envoyé. Espace de travail : :workspace. Annulez-le si vous ne l\'avez pas demandé.',
            'minutes' => ':count minute|:count minutes',
        ],
        'too_late' => [
            'title' => 'Trop tard pour annuler. Le délai d\'envoi est écoulé.',
        ],
        'not_found' => [
            'title' => 'Cet e-mail est introuvable',
        ],
        'scheduled' => [
            'title' => 'E-mail programmé',
            'body' => 'Programmé pour :time (votre heure).',
        ],
        'send_cancelled' => [
            'title' => 'Envoi annulé',
        ],
    ],
    'fields' => [
        'template' => [
            'label' => 'Modèle',
            'placeholder' => 'Appliquer un modèle…',
        ],
        'body' => [
            'label' => 'Corps',
        ],
        'signature' => [
            'label' => 'Signature',
            'placeholder' => 'Aucune signature',
        ],
    ],
    'sections' => [
        'settings' => [
            'description' => 'Options de confidentialité, de programmation et de signature pour cet e-mail.',
        ],
    ],
];
