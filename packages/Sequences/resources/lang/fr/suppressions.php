<?php

declare(strict_types=1);

return [
    'title' => 'Liste d’exclusion',
    'hint' => 'Les séquences n’envoient d’elles-mêmes aucun e-mail à ces adresses. Un rappel d’e-mail devient toujours une tâche, avec un avis.',
    'address' => 'Adresse e-mail',
    'add' => 'Ajouter l’adresse',
    'added' => 'Les séquences n’envoient plus d’e-mails à :address.',
    'invalid' => 'Saisissez une adresse e-mail complète, par exemple nom@entreprise.com.',
    'search' => 'Rechercher des adresses',
    'empty' => 'Aucune adresse pour le moment',
    'empty_hint' => 'Vous trouverez ici les adresses qui se désabonnent, celles qui rebondissent définitivement et celles que vous ajoutez.',
    'no_results' => 'Aucune adresse correspondante',
    'reason_unsubscribed' => 'Désabonnée par le lien',
    'reason_opted_out' => 'Désabonnement enregistré',
    'reason_bounced' => 'Rebond définitif',
    'lift' => 'Retirer',
    'lift_confirm' => 'Retirer de la liste',
    'lift_hint' => 'Les séquences peuvent de nouveau envoyer des e-mails à cette adresse. Rien ne redémarre tout seul.',
    'lifted' => 'L’adresse n’est plus sur la liste.',
    'lift_admin' => 'Seul un propriétaire ou un administrateur peut retirer une adresse.',
    'lift_never' => 'Une adresse désabonnée par le lien reste sur la liste.',
    'limited' => 'Les :count plus récentes sont affichées. Recherchez pour trouver une adresse plus ancienne.',
];
