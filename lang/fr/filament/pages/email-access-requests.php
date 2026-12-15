<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Demandes d\'accès',
    'filters' => [
        'direction' => 'Sens',
        'incoming' => 'Reçues',
        'outgoing' => 'Envoyées',
        'status' => 'Statut',
    ],
    'statuses' => [
        'pending' => 'En attente',
        'approved' => 'Approuvée',
        'denied' => 'Refusée',
        'cancelled' => 'Annulée',
        'expired' => 'Expirée',
    ],
    'columns' => [
        'requested_by' => 'Demandé par',
        'sent_to' => 'Envoyé à',
        'email' => 'E-mail',
        'access' => 'Accès',
        'requested' => 'Demandé',
    ],
    'search' => [
        'placeholder' => 'Rechercher…',
    ],
    'request' => [
        'requested_incoming' => 'a demandé l\'accès',
        'requested_outgoing' => 'vous avez demandé l\'accès',
        'unknown_user' => 'Membre inconnu',
        'email_unavailable' => 'L\'e-mail associé n\'est plus disponible.',
    ],
    'empty' => [
        'filtered_heading' => [
            'pending' => 'Aucune demande en attente',
            'approved' => 'Aucune demande approuvée',
            'denied' => 'Aucune demande refusée',
            'cancelled' => 'Aucune demande annulée',
            'expired' => 'Aucune demande expirée',
        ],
        'filtered_description' => 'Essayez un autre filtre ou effacez le filtre actif.',
        'show_all' => 'Tout afficher',
        'show_sent' => 'Voir les demandes envoyées',
        'unavailable' => 'Cette demande est indisponible.',
        'incoming_heading' => 'Aucune demande reçue',
        'outgoing_heading' => 'Aucune demande envoyée',
        'incoming_description' => 'Quand quelqu\'un demande l\'accès à l\'un de vos e-mails privés, la demande apparaît ici.',
        'outgoing_description' => "Vous n'avez encore demandé l'accès à aucun e-mail.",
    ],
    'actions' => [
        'all_sent' => 'Toutes les demandes envoyées',
        'open_email' => 'Ouvrir l\'e-mail',
        'deny' => [
            'label' => 'Refuser',
            'modal_heading' => 'Refuser la demande d\'accès',
            'modal_description' => 'Refuser la demande d\'accès de :name ?',
            'modal_submit_label' => 'Refuser',
        ],
        'cancel' => [
            'label' => 'Annuler la demande',
            'modal_heading' => 'Annuler la demande d\'accès',
            'modal_description' => 'Retirer votre demande d\'accès à l\'e-mail de :name ?',
            'keep' => 'Conserver la demande',
            'modal_submit_label' => 'Annuler la demande',
        ],
        'fallback_user' => 'ce membre',
    ],
    'notifications' => [
        'approved' => 'Demande d\'accès approuvée.',
        'denied' => 'Demande d\'accès refusée.',
        'cancelled' => 'Demande d\'accès annulée.',
        'no_longer_pending' => 'Cette demande n\'est plus en attente.',
    ],
];
