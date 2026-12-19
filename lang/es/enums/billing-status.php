<?php

declare(strict_types=1);

return [
    'past_due' => 'Pago vencido',
    'subscribed' => 'Suscrito',
    'enterprise' => 'Enterprise',
    'trialing' => 'Prueba',
    'grandfathered' => 'Condiciones anteriores',
    'subscription_ended' => 'Suscripción finalizada',
    'trial_ended' => 'Prueba finalizada',
    'granted' => 'Otorgado',
    'no_subscription' => 'Sin suscripción',
    'descriptions' => [
        'past_due' => 'El último pago falló. El acceso continúa hasta que Stripe cancele la suscripción.',
        'subscribed' => 'Una suscripción de Stripe permite el acceso. El historial de pagos de la suscripción muestra si se ha pagado.',
        'enterprise' => 'Asignado manualmente al plan Enterprise. No existe un precio de autoservicio para este plan.',
        'trialing' => 'El espacio de trabajo está en periodo de prueba.',
        'grandfathered' => 'Existía antes de que se lanzara la facturación, por lo que el acceso alojado seguirá siendo gratuito para siempre.',
        'subscription_ended' => 'La suscripción terminó. El acceso está en pausa hasta que el propietario vuelva a suscribirse.',
        'trial_ended' => 'La prueba venció sin suscripción. El acceso alojado está en pausa hasta que el propietario se suscriba.',
        'granted' => 'Se le asignó un plan de pago manualmente, sin suscripción ni prueba que lo respalde.',
        'no_subscription' => 'Sin suscripción, prueba ni condición histórica. El acceso alojado está en pausa mientras la facturación esté activada.',
    ],
];
