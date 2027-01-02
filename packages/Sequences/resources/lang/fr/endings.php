<?php

declare(strict_types=1);

return [
    'replied' => ':person a répondu',
    'open' => 'Voir',
    'found_yours' => 'Trouvé dans votre :mailbox. Envoyé : :time.',
    'found_theirs' => 'Trouvé dans le :mailbox de :name. Envoyé : :time.',
    'sent_here' => 'Envoyé depuis Relaticle : :time.',
    'ask' => [
        'new_email' => 'Est-ce au sujet de la séquence ?',
        'reply' => 'Est-ce que cela compte comme une réponse ?',
        'meeting' => 'Cette réunion concerne-t-elle cette exécution ?',
        'bounce' => 'S’agit-il d’un rebond définitif ?',
    ],
    'new_email_hint' => 'Cette personne a écrit un nouvel e-mail au lieu de répondre. L’exécution est en pause jusqu’à votre décision.',
    'yes' => 'Oui. Terminer l’exécution',
    'yes_bounce' => 'Oui. Ne plus envoyer à cette adresse',
    'no' => 'Non. Continuer',
    'deadline' => 'Sans réponse de votre part, l’exécution se termine le :date.',
    'away' => 'Absent du bureau. L’exécution reprend d’elle-même le :date.',
    'away_until' => 'Jusqu’au :date',
    'unanswered' => 'Personne n’a répondu à la question à temps',
];
