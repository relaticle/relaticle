<?php

declare(strict_types=1);

return [
    'past_due' => 'Überfällig',
    'subscribed' => 'Abonniert',
    'enterprise' => 'Enterprise',
    'trialing' => 'Testphase',
    'grandfathered' => 'Bestandsschutz',
    'subscription_ended' => 'Abonnement beendet',
    'trial_ended' => 'Testphase beendet',
    'granted' => 'Gewährt',
    'no_subscription' => 'Kein Abonnement',
    'descriptions' => [
        'past_due' => 'Die letzte Zahlung ist fehlgeschlagen. Der Zugriff bleibt offen, bis Stripe das Abonnement kündigt.',
        'subscribed' => 'Ein Stripe-Abonnement gewährt Zugriff. Der Zahlungsverlauf des Abonnements zeigt, ob es bezahlt wurde.',
        'enterprise' => 'Von Hand auf den Enterprise-Tarif gesetzt. Dafür gibt es keinen Preis zur Selbstbuchung.',
        'trialing' => 'Der Arbeitsbereich befindet sich in der Testphase.',
        'grandfathered' => 'Bestand schon vor Einführung der Abrechnung, daher bleibt der gehostete Zugriff dauerhaft kostenlos.',
        'subscription_ended' => 'Das Abonnement ist beendet. Der Zugriff pausiert, bis der Inhaber erneut abonniert.',
        'trial_ended' => 'Testphase ohne Abonnement abgelaufen. Der gehostete Zugriff ist pausiert, bis der Inhaber abonniert.',
        'granted' => 'Von Hand einen bezahlten Tarif erhalten, ohne dahinterliegendes Abonnement oder Testphase.',
        'no_subscription' => 'Kein Abonnement, keine Testphase und keine Bestandsregelung. Der gehostete Zugriff ist pausiert, solange die Abrechnung aktiv ist.',
    ],
];
