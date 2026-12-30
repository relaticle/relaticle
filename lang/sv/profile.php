<?php

declare(strict_types=1);

return [
    'form' => [
        'name' => [
            'label' => 'Namn',
        ],
        'email' => [
            'label' => 'E-post',
        ],
        'profile_photo' => [
            'label' => 'Foto',
        ],
        'timezone' => [
            'label' => 'Tidszon',
            'helper_text' => 'Datum och tider i appen visas i den här tidszonen.',
            'placeholder' => 'Välj en tidszon',
        ],
        'locale' => [
            'label' => 'Språk',
            'helper_text' => 'Appen, e-post och aviseringar använder det här språket.',
            'placeholder' => 'Välj ett språk',
        ],
        'current_password' => [
            'label' => 'Nuvarande lösenord',
        ],
        'new_password' => [
            'label' => 'Nytt lösenord',
        ],
        'confirm_password' => [
            'label' => 'Bekräfta lösenord',
        ],
        'password' => [
            'label' => 'Lösenord',
            'throttled' => 'För många försök. Försök igen om :seconds sekunder.',
        ],
    ],

    'sections' => [
        'update_profile_information' => [
            'title' => 'Profilinformation',
            'description' => 'Uppdatera profilinformationen och e-postadressen för ditt konto.',
        ],
        'update_password' => [
            'title' => 'Uppdatera lösenord',
            'description' => 'Se till att ditt konto använder ett långt, slumpmässigt lösenord för att förbli säkert.',
        ],
        'set_password' => [
            'title' => 'Ange lösenord',
            'description' => 'Lägg till ett lösenord på ditt konto så att du också kan logga in med din e-postadress och lösenord.',
        ],
        'browser_sessions' => [
            'title' => 'Webbläsarsessioner',
            'description' => 'Hantera och logga ut dina aktiva sessioner i andra webbläsare och enheter.',
            'notice' => 'Vid behov kan du logga ut från alla dina andra webbläsarsessioner på alla dina enheter. Några av dina senaste sessioner visas nedan, men listan är inte nödvändigtvis fullständig. Om du tror att ditt konto har blivit komprometterat bör du också byta lösenord.',
            'labels' => [
                'current_device' => 'Den här enheten',
                'last_active' => 'Senast aktiv',
                'unknown_device' => 'Okänd',
            ],
        ],
        'delete_account' => [
            'title' => 'Ta bort konto',
            'description' => 'Ta bort ditt konto permanent efter en ångerperiod på :days dagar.',
            'notice' => 'Din profil och ditt inloggningskonto tas bort permanent efter :days dagar. Arbetsytor som bara du tillhör, inklusive deras CRM-data, tas också bort. Poster i delade arbetsytor finns kvar utan din profil. Logga in före borttagningsdatumet för att avbryta.',
            'confirm_email_label' => 'Skriv in ditt kontos e-postadress för att bekräfta',
            'confirm_email_mismatch' => 'Det stämmer inte överens med ditt kontos e-postadress.',
        ],
        'mfa' => [
            'title' => 'Tvåfaktorsautentisering',
            'description' => 'Kräv en autentiseringskod när du loggar in utan passnyckel.',
            'status_enabled' => 'Tvåfaktorsautentisering är på.',
            'status_disabled' => 'Tvåfaktorsautentisering är av. Slå på det för att skydda ditt konto om ditt lösenord skulle bli stulet.',
            'enable' => 'Slå på',
            'disable' => 'Stäng av',
            'identity_description' => 'Bekräfta din identitet innan du konfigurerar din autentiseringsapp.',
            'continue' => 'Fortsätt',
            'setup_heading' => 'Konfigurera din autentiseringsapp',
            'verify' => 'Verifiera och slå på',
            'recovery_save_heading' => 'Spara dina återställningskoder',
            'recovery_saved' => 'Jag har sparat mina återställningskoder',
            'enable_heading' => 'Slå på tvåfaktorsautentisering',
            'enable_description' => 'Skanna koden med din autentiseringsapp och ange sedan den sexsiffriga koden som visas.',
            'disable_heading' => 'Stäng av tvåfaktorsautentisering',
            'disable_description' => 'Du kommer inte längre att ombes ange en kod när du loggar in.',
            'scan_hint' => 'Skanna den här med din autentiseringsapp.',
            'manual_hint' => 'Kan du inte skanna? Ange den här nyckeln istället:',
            'code_label' => 'Sexsiffrig kod',
            'code_invalid' => 'Koden stämmer inte. Kontrollera din autentiseringsapp och försök igen.',
            'confirm' => 'Bekräfta',
            'enabled_notification' => 'Tvåfaktorsautentisering är på.',
            'disabled_notification' => 'Tvåfaktorsautentisering är av.',
            'recovery_title' => 'Återställningskoder',
            'recovery_description' => 'Spara dessa på en säker plats. Varje kod loggar in dig en gång om du förlorar din autentiseringsapp.',
            'recovery_show' => 'Visa återställningskoder',
            'recovery_regenerate' => 'Generera nya koder',
            'recovery_regenerated' => 'Nya återställningskoder har genererats. De gamla fungerar inte längre.',
            'recovery_heading' => 'Dina återställningskoder',
            'copy' => 'Kopiera',
            'copied' => 'Kopierat',
            'copy_key' => 'Kopiera konfigurationsnyckel',
            'copy_codes' => 'Kopiera alla koder',
        ],

        'passkeys' => [
            'title' => 'Passnycklar',
            'description' => 'Hantera dina passnycklar för lösenordsfri inloggning.',
            'unsupported' => 'Passnycklar stöds inte i den här webbläsaren.',
            'empty' => 'Inga passnycklar ännu. Lägg till en för att logga in utan lösenord.',
            'added' => 'Tillagd :time',
            'last_used' => 'Senast använd :time',
            'add_passkey' => 'Lägg till passnyckel',
            'add_description' => 'Registrera en ny passnyckel för den här enheten för att logga in utan lösenord.',
            'name_label' => 'Namn på passnyckel',
            'name_placeholder' => 't.ex. MacBook Pro, iPhone',
            'default_name' => 'Passnyckel',
            'rename' => 'Byt namn',
            'save' => 'Spara',
            'use_password' => 'Använd lösenord istället',
            'method_hint' => 'Du bekräftar med Face ID, Touch ID eller din passnyckel.',
            'confirmed' => 'Bekräftad',
            'register' => 'Registrera passnyckel',
            'registering' => 'Registrerar...',
            'waiting' => 'Väntar på passnyckel…',
            'cancel' => 'Avbryt',
            'remove' => 'Ta bort',
            'remove_confirm_title' => 'Ta bort passnyckel',
            'remove_confirm' => 'Du kommer inte längre att kunna använda den för att logga in.',
        ],
    ],

    'actions' => [
        'save' => 'Spara',
        'remove_photo' => 'Ta bort foto',
        'delete_account' => 'Ta bort konto',
        'log_out_other_browsers' => 'Logga ut andra webbläsarsessioner',
    ],

    'notifications' => [
        'account_deletion_cancelled' => 'Kontoborttagning avbruten',
        'save' => [
            'success' => 'Sparat.',
        ],
        'photo_removed' => 'Profilfoto borttaget.',
        'photo_remove_failed' => 'Det gick inte att ta bort ditt profilfoto. Försök igen.',
        'logged_out_other_sessions' => [
            'success' => 'Alla andra webbläsarsessioner har loggats ut.',
            'remembered_only' => 'Andra enheter loggas ut när de har varit inaktiva i :minutes minuter. En enhet med Relaticle öppet förblir inloggad. Byt lösenord för att logga ut den direkt.',
        ],
        'delete_account_blocked' => [
            'title' => 'Kontoborttagning blockerad',
        ],
        'passkey_removed' => [
            'success' => 'Passnyckel borttagen.',
        ],
        'passkey_renamed' => [
            'success' => 'Passnyckeln har bytt namn.',
        ],
        'passkey_registration_failed' => [
            'title' => 'Det gick inte att lägga till passnyckeln. Försök igen.',
        ],
        'passkey_confirmation_failed' => [
            'title' => 'Passnyckelverifieringen misslyckades. Försök igen.',
        ],
        'identity_confirmation_failed' => [
            'title' => 'Identitetsbekräftelsen misslyckades. Försök igen.',
        ],
    ],

    'modals' => [
        'delete_account' => [
            'notice' => 'Din profil och ditt inloggningskonto tas bort efter :days dagar. Arbetsytor som bara du tillhör tas också bort. Poster i delade arbetsytor finns kvar. Logga in före borttagningsdatumet för att avbryta.',
        ],
        'log_out_other_browsers' => [
            'title' => 'Logga ut andra webbläsarsessioner',
            'description' => 'Du kommer att loggas ut på alla dina andra enheter.',
        ],
    ],

    'security' => 'Säkerhet',

    'scheduled_deletion_interstitial' => [
        'heading' => 'Ditt konto är schemalagt för borttagning',
        'details' => [
            'account' => 'Din profil och ditt inloggningskonto kommer att tas bort permanent.',
            'deletion_date' => 'Borttagningsdatum:',
            'workspaces' => ':count egenägd arbetsyta och dess CRM-data kommer också att tas bort.|:count egenägda arbetsytor och deras CRM-data kommer också att tas bort.',
            'shared_records' => 'Poster i delade arbetsytor finns kvar utan din profil.',
        ],
        'help' => 'Har du ångrat dig? Behåll ditt konto för att avbryta borttagningen och återställa åtkomsten.',
        'actions' => [
            'cancel_deletion' => [
                'label' => 'Behåll mitt konto',
                'modal_heading' => 'Behålla ditt konto?',
                'modal_description' => 'Din schemalagda borttagning kommer att avbrytas. Du får tillbaka åtkomsten till ditt konto och dina arbetsytor.',
                'modal_submit_label' => 'Ja, behåll mitt konto',
            ],
            'logout' => [
                'label' => 'Logga ut',
            ],
        ],
    ],
];
