<?php

declare(strict_types=1);

return [
    'copy_code' => 'Copier le code dans le presse-papiers',
    'agent_index' => 'Pour les agents IA, toutes les pages de cette documentation sont listées en Markdown sur :url.',
    'stale_translation' => 'Cette page a changé après sa traduction. Vous lisez donc la version anglaise.',
    'menu' => [
        'open_in_chatgpt' => 'Ouvrir dans ChatGPT',
        'open_in_claude' => 'Ouvrir dans Claude',
        'prompt' => 'Lisez :url et répondez à mes questions à ce sujet.',
    ],
    'feedback' => [
        'question' => 'Cette page vous a-t-elle été utile ?',
        'yes' => 'Oui',
        'no' => 'Non',
        'comment_label' => 'Qu\'est-ce qui manquait ou était incorrect ?',
        'comment_hint' => 'Facultatif, 500 caractères maximum.',
        'send' => 'Envoyer',
        'thanks' => 'Merci pour votre retour.',
        'failed' => 'Votre réponse n\'a pas été envoyée. Veuillez réessayer.',
        'reload' => 'Votre session a expiré. Rechargez la page et réessayez.',
    ],
    'hub' => [
        'questions_heading' => 'Questions fréquentes',
        'questions' => [
            'help' => [
                'custom_attribute' => ['question' => 'Comment ajouter un attribut personnalisé ?', 'search' => 'ajouter attribut'],
                'roles' => ['question' => 'Que peut faire chaque rôle ?', 'search' => 'rôles'],
                'restore' => ['question' => 'Puis-je restaurer un enregistrement supprimé ?', 'search' => 'restaurer supprimé'],
                'approval' => ['question' => 'L\'assistant IA modifie-t-il des enregistrements sans demander ?', 'search' => 'approuver changements'],
            ],
            'docs' => [
                'docker' => ['question' => 'Comment auto-héberger Relaticle avec Docker ?', 'search' => 'auto-hébergement docker'],
                'upgrade' => ['question' => 'Comment mettre à niveau une installation auto-hébergée ?', 'search' => 'mettre à niveau'],
                'authentication' => ['question' => 'Comment authentifier les requêtes à l\'API REST ?', 'search' => 'api authentification'],
                'rate_limits' => ['question' => 'Quelles sont les limites de débit de l\'API REST ?', 'search' => 'limites de débit de l\'api'],
            ],
        ],
        'start_here' => 'Commencez ici',
        'start_here_intro' => 'D\'un espace de travail vide à un pipeline opérationnel.',
        'connect_agent' => 'Connectez un agent IA',
        'connect_agent_intro' => 'Consultez et mettez à jour votre CRM depuis l\'assistant que vous utilisez déjà.',
        'browse' => 'Parcourir par thème',
        'building' => 'Vous développez sur Relaticle ?',
    ],
    'tabs' => [
        'help' => 'Aide',
        'developers' => 'Développeurs',
        'api' => 'API',
    ],
    'facts' => [
        'plan' => 'Offre',
        'workspace_requests' => 'Requêtes par minute et par espace de travail',
        'token_reads' => 'Lectures par minute et par jeton',
        'token_writes' => 'Écritures par minute et par jeton',
        'billed_monthly' => 'Facturation mensuelle',
        'billed_yearly' => 'Facturation annuelle',
        'credits' => 'Crédits d\'IA par mois',
        'mailboxes' => 'Boîtes mail connectées',
        'throughput' => 'Débit de l\'API REST et du MCP server',
        'messages' => 'Messages par minute',
        'a_month' => ':price par mois',
        'a_year' => ':price par an (:per_month par mois)',
        'from_a_year' => 'À partir de :price par an',
        'yearly_only' => 'Annuel uniquement',
        'unlimited' => 'Illimité',
        'standard_throughput' => 'Standard',
        'multiplied_throughput' => ':multiplierx le standard',
        'trial' => 'Essai :plan',
    ],
];
