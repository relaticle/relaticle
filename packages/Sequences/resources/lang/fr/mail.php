<?php

declare(strict_types=1);

return [
    'new_unnamed' => 'Nouvelle conversation. Outlook n’avait pas rattaché l’e-mail précédent après un jour.',
    'new_unavailable' => 'Nouvelle conversation. L’e-mail précédent n’est pas dans cette boîte.',
    'unsubscribe' => [
        'default' => 'Se désabonner de ces e-mails',
        'short' => 'Se désabonner',
        'polite' => 'Si vous préférez ne plus recevoir mes e-mails, désabonnez-vous ici',
        'person' => 'Vous n’êtes pas la bonne personne ? Se désabonner',
    ],
    'address' => [
        'title' => 'Séquences',
        'description' => 'Ce qui termine chaque e-mail d’une séquence.',
        'label' => 'Adresse postale',
        'help' => 'Facultatif. Elle figure sous le lien de désabonnement de chaque e-mail envoyé par une séquence. La loi américaine l’exige dans les e-mails commerciaux. Les e-mails déjà préparés ne changent pas.',
    ],
    'files' => 'Fichiers',
    'too_many' => 'Un e-mail peut contenir :files fichiers au maximum.',
    'not_image' => 'Non ajouté : :files. Ajoutez une image JPG, PNG, GIF ou WebP.',
    'upload_failed' => 'Le fichier n’est pas arrivé. Vérifiez votre connexion et réessayez.',
    'files_gone' => 'Un fichier ou une image de l’étape :position est introuvable. Retirez-le et ajoutez-le de nouveau.',
    'files_too_large' => 'Les fichiers de l’étape :position sont trop volumineux pour :provider. Chaque fichier doit faire moins de :max, et tous les fichiers ensemble moins de :total.',
    'editor' => [
        'strike' => 'Barré',
        'link' => 'Lien',
        'link_address' => 'Adresse du lien',
        'link_apply' => 'Appliquer',
        'link_remove' => 'Retirer le lien',
        'link_invalid' => 'Saisissez une adresse web comme acme.com ou une adresse e-mail.',
        'bullets' => 'Liste à puces',
        'numbers' => 'Liste numérotée',
        'image' => 'Image',
        'file' => 'Fichier',
        'remove_file' => 'Retirer :name',
        'uploading' => 'Envoi en cours',
        'same_conversation' => 'Même conversation',
        'signature' => 'Signature de la boîte qui envoie',
    ],
    'settings' => [
        'heading' => 'E-mails',
        'conversation' => 'Une seule conversation',
        'conversation_hint' => 'Chaque e-mail répond au précédent, avec « Re: » et le premier objet. Désactivez cette option pour donner à chaque e-mail son propre objet.',
        'signature' => 'Signature',
        'signature_hint' => 'Ajoute la signature par défaut de la boîte qui envoie l’e-mail.',
        'unsubscribe' => 'Lien de désinscription',
        'unsubscribe_hint' => 'Chaque e-mail que Relaticle envoie pour cette séquence se termine par ce lien. L’adresse postale des paramètres de l’espace de travail figure en dessous.',
    ],
];
