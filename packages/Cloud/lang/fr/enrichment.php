<?php

declare(strict_types=1);

return [
    'action' => 'Enrichir',
    'find' => 'Rechercher un profil LinkedIn',
    'simulation' => 'Simulation uniquement. Aucune donnée ne quitte Relaticle. Cette recherche compte parmi les :limit recherches de test mensuelles de HQ.',
    'email' => 'Descovo via Treg : :email',
    'fallback' => 'Si la recherche par e-mail ne donne rien, HarvestAPI utilise ces données via Treg : :inputs',
    'review' => 'Choisissez un profil pour enregistrer uniquement son URL LinkedIn. Ces suggestions sont simulées et expirent dans 10 minutes.',
    'profile' => 'Profil LinkedIn',
    'open' => 'Ouvrir le profil',
    'save' => 'Enregistrer l’URL LinkedIn',
    'dismiss' => 'Ignorer',
    'saved' => 'URL LinkedIn enregistrée.',
    'choose' => 'Sélectionnez un profil avant d’enregistrer.',
    'restricted' => 'Recherche restreinte. Cette personne doit avoir une adresse e-mail approuvée séparément et ne faire l’objet d’aucune restriction active.',
    'busy' => 'Une recherche est déjà en cours. Réessayez une fois qu’elle sera terminée.',
    'limit' => 'HQ a épuisé ses recherches de test pour ce mois. Le quota se renouvelle le premier jour du mois à 00:00 UTC.',
    'expired' => 'Cette vérification a expiré ou a été fermée. Lancez une nouvelle recherche.',
    'failed' => 'La recherche a échoué. Réessayez.',
    'changed' => 'Les données de cette personne ou son autorisation ont changé. Vérifiez la fiche avant de réessayer.',
    'empty' => 'Aucun profil LinkedIn correspondant trouvé.',
    'edit_conflict' => 'Quelqu’un a modifié l’URL LinkedIn. Vérifiez la valeur actuelle avant d’enregistrer vos modifications.',
    'evidence' => [
        'email' => 'Profil trouvé grâce à l’adresse e-mail.',
        'name_match' => 'Le nom correspond.',
        'name_missing' => 'Nom complet indisponible pour la comparaison.',
        'name_conflict' => 'Le nom ne correspond pas.',
        'company_current' => 'L’employeur actuel correspond.',
        'company_former' => 'A travaillé chez :company.',
        'company_former_unnamed' => 'Un ancien employeur correspond.',
        'company_none' => 'Aucun employeur ne correspond.',
    ],
];
