<?php

declare(strict_types=1);

return [
    'edit_conflict' => 'Quelqu’un a modifié ce champ. Vérifiez la valeur actuelle avant d’enregistrer vos modifications.',
    'autofill' => [
        'label' => 'Remplir automatiquement',
        'off' => 'Désactivé',
        'ai' => 'Avec l\'IA',
        'mode_required' => 'Choisissez comment cet attribut se remplit.',
        'prompt_required' => 'Écrivez ce que l\'IA doit remplir.',
        'prompt' => 'Consigne',
        'template' => 'Partir d\'un modèle',
        'templates' => [
            'summarize' => ['label' => 'Résumer cet enregistrement', 'prompt' => 'Résume cet enregistrement en deux phrases.'],
            'describe' => ['label' => 'Décrire cette entreprise', 'prompt' => 'Décris en une phrase ce que fait cette entreprise.'],
            'news' => ['label' => 'Actualités récentes', 'prompt' => 'Trouve les actualités les plus récentes sur cet enregistrement et résume-les en deux phrases.'],
        ],
        'web' => 'Chercher sur le web',
        'web_help' => 'Jusqu\'à 3 recherches et 3 pages lues par enregistrement. Votre espace de travail doit autoriser la recherche web.',
        'run' => 'Remplir avec l\'IA',
        'run_column' => 'Remplir une colonne avec l\'IA',
        'attribute' => 'Attribut',
        'confirm' => 'Remplir',
        'cost' => '{1} Remplit 1 valeur pour au plus :credits crédits IA.|[2,*] Remplit :count valeurs pour au plus :credits crédits IA.',
        'free' => '{1} Remplit 1 valeur.|[2,*] Remplit :count valeurs.',
        'nothing' => 'Toutes les valeurs sont déjà remplies.',
        'queued' => 'L\'IA remplit les valeurs. Chacune apparaît dès qu\'elle est prête.',
        'credits' => 'Votre espace de travail n\'a plus de crédits IA.',
        'partial' => 'L\'IA remplit :queued valeurs sur :count. Votre espace de travail n\'a plus de crédits IA pour le reste.',
        'confidence' => 'Confiance de :percent %',
        'never' => 'Pas encore rempli par l\'IA',
        'sources' => 'Sources',
    ],
    'badge' => 'Enrichi',
    'marker' => [
        'enriched' => 'Cet attribut est enrichi. Relaticle le remplit avec des données de GetLeads, Descovo, Crawl4AI et HarvestAPI.',
        'ai_autofill' => 'Remplissage par IA',
    ],
    'attributes' => [
        'location' => 'Localisation',
        'description' => 'Description',
        'industry' => 'Secteur',
        'employee_range' => 'Tranche d\'effectif',
        'founded_year' => 'Année de création',
        'revenue_range' => 'Tranche de chiffre d\'affaires',
    ],
];
