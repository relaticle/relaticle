<?php

declare(strict_types=1);

return [
    'button' => 'IA',
    'add' => 'Ajouter un texte IA',
    'instruction' => 'Que doit écrire l’IA ?',
    'instruction_placeholder' => 'Une phrase sur sa dernière commande',
    'length' => 'Longueur',
    'sentence' => 'Une phrase',
    'paragraph' => 'Un paragraphe',
    'insert' => 'Insérer',
    'update' => 'Mettre à jour',
    'required' => 'Indiquez ce que l’IA doit écrire.',
    'hint' => 'L’IA écrit ce texte pour chaque personne à l’échéance de l’étape, à partir des informations de votre CRM. Une personne le lit avant l’envoi de l’e-mail.',
    'cost' => 'Chaque texte utilise 1 crédit IA.',
    'needs_reader' => 'Un texte IA doit être lu par une personne, et personne ne lit un e-mail automatique avant son envoi. Choisissez un brouillon à vérifier ou un rappel pour cette étape.',
    'unwritten' => 'L’IA écrit ce texte à l’échéance de l’étape.',
    'wait' => 'L’IA écrit le texte de cette étape. Il est prêt dans quelques minutes.',
    'ai_failed' => 'L’IA n’a pas pu écrire le texte de cette étape. Rien n’a été envoyé, et un texte échoué n’utilise aucun crédit. Vérifiez que l’enregistrement contient ce dont le texte doit parler, puis vérifiez de nouveau. Si rien ne manque, le service d’IA est peut-être en panne : réessayez plus tard.',
    'ai_credits' => 'Cet espace de travail n’a plus de crédits IA, le texte de cette étape n’est donc pas écrit. Rien n’a été envoyé. Vérifiez de nouveau dès qu’il y a des crédits.',
    'automatic' => 'L’étape :position contient un texte IA, et personne ne lit un e-mail automatique avant son envoi. Utilisez un brouillon ou un rappel pour cette étape.',
    'body_only' => 'L’étape :position utilise un texte IA dans l’objet ou avec une valeur de remplacement. Un texte IA se place dans le message et n’a pas de valeur de remplacement.',
    'invalid' => 'Un texte IA demande une consigne de 1 000 caractères au plus et une longueur, sentence ou paragraph. Un e-mail en contient :max au plus.',
];
