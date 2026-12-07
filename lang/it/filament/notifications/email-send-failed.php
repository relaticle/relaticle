<?php

declare(strict_types=1);

return [
    'title' => '{1}Email non inviata|[2,*]:count email non inviate',
    'partial_title' => 'Inviate: :sent, non inviate: :failed',
    'retry' => [
        'body_one' => '":subject" non è stata inviata. Controllala nella posta in uscita, sezione Non riuscite, e riprova.',
        'body_many' => 'Controllale nella posta in uscita, sezione Non riuscite, e riprova.',
        'action' => 'Visualizza email non riuscite',
    ],
    'reconnect' => [
        'body_one' => '":subject" non è stata inviata perché la sua casella di posta deve essere ricollegata. Ricollegala, poi riprova a inviare l\'email dalla posta in uscita.',
        'body_many' => 'La loro casella di posta deve essere ricollegata. Ricollegala, poi riprova a inviarle dalla posta in uscita.',
        'action' => 'Ricollega account',
    ],
    'subscribe' => [
        'body_one' => '":subject" non è stata inviata perché :workspace è sospeso. Quando lo spazio di lavoro sarà riaperto, riprova a inviare l\'email dalla posta in uscita.',
        'body_many' => 'Non sono state inviate perché :workspace è sospeso. Quando lo spazio di lavoro sarà riaperto, riprova a inviarle dalla posta in uscita.',
        'action' => 'Visualizza fatturazione',
    ],
    'reasons' => [
        'mailbox_needs_reconnect' => 'La casella di posta deve essere ricollegata prima di poter inviare questa email.',
        'workspace_paused' => 'Lo spazio di lavoro era sospeso quando era previsto l\'invio di questa email, quindi non è stata inviata.',
        'agent_connection_revoked' => 'La connessione dell\'assistente che aveva messo in coda questa email è stata rimossa prima dell\'invio previsto, quindi non è stata inviata.',
        'agent_send_not_allowed' => 'Il tuo ruolo in questo spazio di lavoro non consente più a un assistente di inviare email per tuo conto, quindi non è stata inviata.',
        'agent_send_permission_removed' => 'Il token di accesso che ha messo in coda questa email ha perso il permesso di inviare email prima della scadenza, quindi non è stata inviata.',
    ],
];
