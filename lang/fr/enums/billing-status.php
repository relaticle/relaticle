<?php

declare(strict_types=1);

return [
    'past_due' => 'Paiement en retard',
    'subscribed' => 'Abonné',
    'enterprise' => 'Enterprise',
    'trialing' => 'Essai',
    'grandfathered' => 'Droits acquis',
    'subscription_ended' => 'Abonnement terminé',
    'trial_ended' => 'Essai terminé',
    'granted' => 'Accordé',
    'no_subscription' => 'Sans abonnement',
    'descriptions' => [
        'past_due' => 'Le dernier paiement a échoué. L’accès reste ouvert jusqu’à la résiliation par Stripe.',
        'subscribed' => 'Un abonnement Stripe donne accès au service. L’historique des paiements de l’abonnement indique s’il a été payé.',
        'enterprise' => 'Placé manuellement sur l\'offre Enterprise. Aucun tarif en libre-service n\'existe pour elle.',
        'trialing' => 'L’espace de travail est en période d’essai.',
        'grandfathered' => 'Existait avant le lancement de la facturation, donc l\'accès hébergé reste gratuit pour toujours.',
        'subscription_ended' => 'L’abonnement a pris fin. L’accès est suspendu jusqu’à ce que le propriétaire se réabonne.',
        'trial_ended' => 'L’essai a pris fin sans abonnement. L’accès est suspendu jusqu’à ce que le propriétaire s’abonne.',
        'granted' => 'Offre payante accordée manuellement, sans abonnement ni essai derrière.',
        'no_subscription' => 'Aucun abonnement, essai ou statut d\'ancien client. L\'accès hébergé est suspendu tant que la facturation est active.',
    ],
];
