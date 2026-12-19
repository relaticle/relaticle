<?php

declare(strict_types=1);

return [
    'title' => '{1}E-post skickades inte|[2,*]:count e-postmeddelanden skickades inte',
    'partial_title' => ':sent skickat, :failed skickades inte',
    'retry' => [
        'body_one' => '":subject" skickades inte. Granska det i utkorgen under Misslyckade och försök igen.',
        'body_many' => 'Granska dem i utkorgen under Misslyckade och försök igen.',
        'action' => 'Visa misslyckade utskick',
    ],
    'reconnect' => [
        'body_one' => '":subject" skickades inte eftersom brevlådan behöver återanslutas. Återanslut den och försök sedan skicka e-postmeddelandet igen från utkorgen.',
        'body_many' => 'Brevlådan behöver återanslutas. Återanslut den och försök sedan skicka dem igen från utkorgen.',
        'action' => 'Återanslut konto',
    ],
    'subscribe' => [
        'body_one' => '":subject" skickades inte eftersom :workspace är pausad. När arbetsytan har öppnats igen kan du försöka skicka e-postmeddelandet igen från utkorgen.',
        'body_many' => 'De skickades inte eftersom :workspace är pausad. När arbetsytan har öppnats igen kan du försöka skicka dem igen från utkorgen.',
        'action' => 'Visa fakturering',
    ],
    'reasons' => [
        'mailbox_needs_reconnect' => 'Brevlådan behöver återanslutas innan det här e-postmeddelandet kan skickas.',
        'workspace_paused' => 'Arbetsytan var pausad när det här e-postmeddelandet skulle skickas, så det skickades inte.',
        'agent_connection_revoked' => 'Assistentkopplingen som köade det här e-postmeddelandet togs bort innan det skulle skickas, så det skickades inte.',
        'agent_send_not_allowed' => 'Din roll i den här arbetsytan tillåter inte längre att en assistent skickar e-post åt dig, så det skickades inte.',
        'agent_send_permission_removed' => 'Åtkomsttoken som köade det här e-postmeddelandet förlorade sin behörighet att skicka e-post innan det skulle skickas, så det skickades inte.',
    ],
];
