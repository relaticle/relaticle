<?php

declare(strict_types=1);

return [
    'navigation_label' => 'E-mails',
    'account_filter' => [
        'label' => 'Boîte mail',
    ],
    'tabs' => [
        'drafts' => 'Brouillons',
        'outbox' => 'Boîte d\'envoi',
        'templates' => 'Modèles',
    ],
    'drafts' => [
        'columns' => [
            'subject' => 'Brouillon',
            'last_edited' => 'Dernière modification',
        ],
        'actions' => [
            'open' => 'Continuer la rédaction',
            'delete' => 'Supprimer le brouillon',
            'delete_selected' => 'Supprimer les brouillons',
        ],
        'empty' => [
            'heading' => 'Aucun brouillon',
            'description' => 'Les messages que vous fermez avant l\'envoi sont enregistrés ici.',
        ],
        'notifications' => [
            'deleted' => 'Brouillon supprimé',
            'bulk_deleted' => '{1}1 brouillon supprimé|[2,*]:count brouillons supprimés',
        ],
    ],
    'outbox' => [
        'empty' => [
            'heading' => 'Aucun e-mail dans la boîte d\'envoi',
            'description' => 'Les e-mails en file d\'attente et programmés apparaissent ici jusqu\'à leur envoi.',
        ],
    ],
    'search' => [
        'placeholder' => 'Rechercher des e-mails…',
        'clear' => 'Effacer la recherche',
    ],
    'subject' => [
        'none' => '(sans objet)',
        'hidden' => '(objet masqué)',
    ],
    'pagination' => [
        'previous' => 'Précédent',
        'next' => 'Suivant',
        'range' => ':first–:last sur :total',
    ],
    'list_empty' => [
        'no_results' => 'Aucun résultat pour « :search »',
        'all' => 'Aucun e-mail',
        'sent' => 'Aucun e-mail envoyé',
        'inbox' => 'Aucun e-mail reçu',
    ],
    'list_row' => [
        'via' => 'via :name',
        'via_mailboxes' => '{1}via 1 boîte mail|[2,*]via :count boîtes mail',
        'access_granted_via' => 'Accès accordé via',
        'timestamp_yesterday' => 'Hier, :time',
        'request_access' => 'Demander l\'accès à :name',
        'requested' => 'Demandé',
        'opening' => 'Ouverture…',
    ],
    'pending_access' => [
        'heading' => '{1}1 demande d\'accès en attente|[2,*]:count demandes d\'accès en attente',
        'unknown_user' => 'Membre inconnu',
        'approve' => 'Approuver',
        'deny' => 'Refuser',
    ],
    'compose' => [
        'label' => 'Rédiger',
        'notifications' => [
            'queued' => [
                'title' => 'E-mail en file d\'attente pour envoi',
                'body' => 'Votre e-mail est en cours d\'envoi.',
            ],
        ],
    ],
    'privacy_gate' => [
        'metadata_only' => [
            'heading' => 'Le corps et l\'objet de l\'e-mail sont restreints',
            'description' => 'Vous voyez les participants et la date. Demandez l\'accès pour voir l\'objet et le corps.',
        ],
        'subject_only' => [
            'heading' => 'Le corps de l\'e-mail est restreint',
            'description' => 'Vous voyez l\'objet. Le corps complet de l\'e-mail est masqué. Demandez l\'accès pour en voir plus.',
        ],
        'private' => [
            'heading' => 'Cet e-mail est privé',
            'description' => 'Seul le propriétaire de l\'e-mail peut voir ce contenu.',
        ],
        'request_hint' => 'Sélectionnez :action ci-dessus pour demander plus d\'accès.',
        'request_pending' => 'Votre demande d\'accès est en attente.',
    ],
    'reader' => [
        'heading' => 'Voir l\'e-mail',
        'internal' => 'E-mail interne. Seuls les membres de l\'espace de travail peuvent le voir.',
        'unknown_sender' => '(expéditeur inconnu)',
        'no_body' => '(aucun corps de message)',
        'attachments' => [
            'unnamed' => 'Fichier sans nom',
            'processing' => 'traitement…',
        ],
    ],
    'back_to_list' => 'Retour à la liste',
    'recipients' => [
        'from' => 'De',
        'to' => 'à',
        'to_heading' => 'À',
        'cc' => 'cc',
        'cc_heading' => 'Cc',
        'more' => '{1}et 1 autre|[2,*]et :count autres',
        'details' => 'Expéditeur et destinataires',
    ],
    'row_actions' => [
        'label' => 'Actions sur l\'e-mail',
    ],
    'mark_all_read' => [
        'label' => 'Tout marquer comme lu',
    ],
    'reply_forward' => [
        'modal_headings' => [
            'reply_all' => 'Répondre à tous',
            'forward' => 'Transférer',
            'reply' => 'Répondre',
        ],
        'notifications' => [
            'queued' => [
                'title' => 'E-mail en file d\'attente pour envoi',
            ],
        ],
    ],
    'sharing' => [
        'label' => 'Partage',
        'modal_heading' => 'Paramètres de partage',
        'fields' => [
            'privacy_tier' => [
                'label' => 'Qui peut voir cet e-mail ?',
            ],
            'shares' => [
                'label' => 'Partager avec des membres précis',
                'description' => 'Donnez à certains membres plus d\'accès que le paramètre ci-dessus.',
                'add_action_label' => 'Ajouter un membre',
                'new_item' => 'Nouveau membre',
            ],
            'shared_with' => [
                'label' => 'Membre',
                'placeholder' => 'Choisir un membre…',
            ],
            'tier' => [
                'label' => 'Niveau d\'accès',
            ],
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Paramètres de partage enregistrés.',
            ],
        ],
    ],
    'request_access' => [
        'label' => 'Demander l\'accès',
        'fields' => [
            'tier_requested' => [
                'label' => 'Niveau d\'accès demandé',
            ],
        ],
        'notifications' => [
            'pending' => [
                'title' => 'Vous avez déjà une demande en attente pour cet e-mail.',
            ],
            'sent' => [
                'title' => 'Demande d\'accès envoyée.',
            ],
        ],
    ],
    'compose_form' => [
        'signature' => [
            'label' => 'Signature',
        ],
    ],
    'views' => [
        'needs_reply' => 'À répondre',
        'awaiting_reply' => 'En attente de réponse',
        'all' => 'Toutes',
        'unlinked' => 'Non liées',
        'automated' => 'Automatiques',
        'done' => 'Terminées',
        'newer' => 'Plus récentes',
        'older' => 'Plus anciennes',
        'empty' => [
            'needs_reply' => 'Rien ne vous attend.',
            'awaiting_reply' => 'Personne ne vous doit de réponse.',
            'all' => 'Aucune conversation pour le moment.',
            'unlinked' => 'Chaque conversation est liée à une fiche.',
            'automated' => 'Aucun e-mail automatique.',
            'done' => 'Les conversations marquées comme terminées apparaissent ici. Elles reviennent quand quelqu\'un écrit à nouveau.',
        ],
        'no_match' => 'Aucune conversation ne correspond.',
        'no_match_hint' => 'La recherche porte sur les objets et corps que vous pouvez lire, ainsi que sur tous les noms et adresses.',
    ],
    'filters' => [
        'on_or_before' => 'au plus tard le :date',
        'mailbox' => 'Boîte mail',
        'from' => 'De',
        'to' => 'À',
        'direction' => 'Direction',
        'has_attachment' => 'Avec pièce jointe',
        'sent_at' => 'Date',
        'record' => 'Lié à',
        'category' => 'Catégorie',
        'label' => 'Filtres',
        'chip' => ':filter : :value',
        'apply' => 'Appliquer',
        'remove' => 'Retirer le filtre :filter',
        'edit' => 'Modifier le filtre :filter en texte',
        'clear_all' => 'Tout effacer',
        'yes' => 'Oui',
        'no' => 'Non',
        'after' => 'après le :date',
        'before' => 'avant le :date',
        'starts_with' => 'commençant par :name',
        'count' => '{1}1 sélectionné|[2,*]:count sélectionnés',
        'one_record_type' => 'Choisissez des enregistrements d\'un seul type : entreprises, personnes ou opportunités.',
        'ignored' => 'Le filtre de ce lien a été ignoré. :reason',
        'fields' => [
            'mailboxes' => 'Boîtes mail',
            'after' => 'Le ou après',
            'before' => 'Le ou avant',
            'records' => 'Enregistrements',
            'categories' => 'Catégories',
        ],
    ],
    'conversation_row' => [
        'me' => 'Moi',
        'unread' => 'Non lu',
        'unlinked' => 'Non liée',
        'more_records' => '+:count',
    ],
    'triage' => [
        'too_many' => 'Sélectionnez au plus :max conversations à la fois.',
        'stale' => 'La liste a changé. Actualisez-la et réessayez.',
        'skipped' => [
            'not_available' => 'non disponible',
            'not_in_your_mailbox' => 'absente de votre boîte mail',
        ],
        'done_badge' => 'Terminée',
        'actions' => [
            'done' => 'Terminer',
            'reopen' => 'Rouvrir',
            'mark_read' => 'Marquer comme lue',
            'mark_unread' => 'Marquer comme non lue',
        ],
        'selection' => [
            'toolbar' => 'Conversations sélectionnées',
            'count' => ':count sélectionnée(s)',
            'select' => 'Sélectionner :subject',
            'select_page' => 'Tout sélectionner sur cette page',
            'clear' => 'Effacer la sélection',
        ],
        'toast' => [
            'markDone' => 'Conversation terminée dans Relaticle.|:count conversations terminées dans Relaticle.',
            'reopen' => 'Conversation rouverte.|:count conversations rouvertes.',
            'markRead' => 'Conversation marquée comme lue.|:count conversations marquées comme lues.',
            'markUnread' => 'Conversation marquée comme non lue.|:count conversations marquées comme non lues.',
            'unchanged' => [
                'markDone' => 'Conversation déjà terminée.|:count conversations déjà terminées.',
                'reopen' => 'Conversation déjà ouverte.|:count conversations déjà ouvertes.',
                'markRead' => 'Conversation déjà lue.|:count conversations déjà lues.',
                'markUnread' => 'Conversation déjà non lue.|:count conversations déjà non lues.',
            ],
            'skipped' => ':count ignorée(s) : :reason.',
            'undo' => 'Annuler',
            'undo_hint' => 'Annulation possible pendant 5 secondes.',
            'undo_key_hint' => 'Appuyez sur Z pour annuler.',
            'dismiss' => 'Fermer',
        ],
    ],
    'shortcuts' => [
        'heading' => 'Raccourcis clavier',
        'close' => 'Fermer',
        'single_keys_on' => 'Les raccourcis à une touche sont activés.',
        'single_keys_off' => 'Les raccourcis à une touche sont désactivés.',
        'profile_link' => 'Modifier dans votre profil',
        'labels' => [
            'next' => 'Conversation suivante',
            'previous' => 'Conversation précédente',
            'open' => 'Ouvrir la conversation',
            'close' => 'Fermer',
            'clear_selection' => 'Effacer la sélection',
            'reply' => 'Répondre',
            'reply_all' => 'Répondre à tous',
            'forward' => 'Transférer',
            'done' => 'Terminer ou rouvrir',
            'mark_unread' => 'Marquer comme non lue',
            'focus_search' => 'Rechercher',
            'compose' => 'Nouvel e-mail',
            'help' => 'Raccourcis clavier',
            'undo' => 'Annuler',
            'select' => 'Sélectionner la conversation',
            'link' => 'Lier un enregistrement',
            'send' => 'Envoyer l\'e-mail',
            'send_later' => 'Envoyer plus tard',
            'draft_with_rela' => 'Rédiger avec Rela',
            'summarize' => 'Résumer la conversation',
        ],
        'scopes' => [
            'list' => 'Liste des conversations',
            'reader' => 'Lecture d\'une conversation',
            'composer' => 'Rédaction d\'un e-mail',
            'global' => 'Partout',
        ],
    ],
    'drawer' => [
        'reply' => 'Répondre',
        'source' => 'Visible via la boîte mail de :name',
        'previous' => 'Conversation précédente',
        'next' => 'Conversation suivante',
        'resize' => 'Redimensionner le lecteur',
        'resize_value' => ':width %',
        'not_available' => 'Cet e-mail ne vous est pas accessible.',
        'gate' => [
            'metadata_only' => [
                'heading' => 'Vous voyez qui et quand',
                'description' => ':name ne partage que l\'auteur et la date de cet e-mail.',
            ],
            'subject' => [
                'heading' => 'Vous voyez l\'objet',
                'description' => ':name ne partage que l\'objet de cet e-mail.',
            ],
            'request' => 'Demander l\'accès',
            'requested' => 'Demandé',
        ],
        'links' => [
            'add' => 'Lier un enregistrement',
            'menu' => 'Options pour :name',
            'open' => 'Ouvrir l\'enregistrement',
            'unlink' => 'Délier',
            'unlink_named' => 'Délier :name',
            'more' => '{1}+1 autre enregistrement lié|[2,*]+:count autres enregistrements liés',
            'not_reached' => 'Seules les personnes qui détiennent cette conversation, ou qui y ont reçu un accès complet, peuvent modifier ses enregistrements.',
            'this_record' => 'cet enregistrement',
            'types' => [
                'company' => 'Entreprise',
                'people' => 'Personne',
                'opportunity' => 'Opportunité',
            ],
            'picker' => [
                'heading' => 'Lier cette conversation à un enregistrement',
                'description' => 'Vos collègues verront cette conversation sur l\'enregistrement à votre niveau de partage.',
                'type' => 'Type',
                'record' => 'Enregistrement',
                'search' => 'Saisissez un nom pour rechercher',
                'submit' => 'Lier',
            ],
            'confirm' => [
                'heading' => 'Retirer cette conversation de :name ?',
                'description' => 'Elle reste dans vos e-mails et ne sera plus liée automatiquement à :name.',
                'submit' => 'Délier',
            ],
            'notifications' => [
                'linked' => 'Liée à :name',
                'unlinked' => 'Retirée de :name',
                'unlinked_teammate_keeps' => 'Vos copies ont été retirées. La copie d\'un collègue la garde sur :name.',
                'nothing_restored' => 'Rien à remettre sur :name. Cela a peut-être changé depuis.',
                'undo' => 'Annuler',
            ],
        ],
    ],
    'health' => [
        'nav_badge' => '!',
        'nav_tooltip' => 'L\'une de vos boîtes mail requiert votre attention',
    ],
    'categories' => [
        'scheduling' => 'Planification',
        'marketing' => 'Marketing',
        'invoice' => 'Facture',
        'support' => 'Support',
        'sales' => 'Ventes',
        'personal' => 'Personnel',
        'other' => 'Autre',
    ],
    'automated_reasons' => [
        'list' => 'Liste de diffusion',
        'auto_submitted' => 'Réponse automatique',
        'bulk' => 'E-mail de masse',
        'role_sender' => 'Envoyé depuis une adresse générique comme no-reply ou marketing',
        'provider_category' => 'Classé dans une catégorie Gmail',
    ],
    'unlinked_senders' => [
        'conversations' => '{1} :count conversation|[2,*] :count conversations',
        'wrote' => '{1} Vous avez écrit une fois|[2,*] Vous avez écrit :count fois',
        'expand' => 'Afficher les conversations de :name',
        'link' => 'Lier',
        'newer' => 'Plus récents',
        'older' => 'Plus anciens',
        'create_person' => [
            'label' => 'Créer une personne',
            'heading' => 'Créer une personne pour cet expéditeur',
            'submit' => 'Créer',
            'exists_heading' => ':name a déjà cette adresse',
            'exists_description' => 'Liez les conversations de :address à :name au lieu de créer une deuxième personne.',
            'link_to' => 'Lier à :name',
            'kept_removed' => '{1}Une conversation retirée plus tôt de :name reste retirée.|[2,*]:count conversations retirées plus tôt de :name restent retirées.',
        ],
        'link_existing' => [
            'label' => 'Lier à une personne existante',
            'heading' => 'Ajouter :address à une personne',
            'submit' => 'Ajouter l\'adresse',
        ],
        'fields' => [
            'name' => 'Nom',
            'email' => 'Adresse e-mail',
            'person' => 'Personne',
        ],
        'notifications' => [
            'created' => 'Personne :name créée',
            'added' => ':address ajoutée à :name',
        ],
    ],
];
