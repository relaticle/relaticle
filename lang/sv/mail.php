<?php

declare(strict_types=1);

return [
    'fallback_link' => 'Om knappen inte fungerar kopierar du länken nedan till din webbläsare:',

    'footer' => [
        'settings' => 'Aviseringsinställningar',
        'unsubscribe' => 'Avsluta prenumerationen på den dagliga sammanfattningen',
        'copyright' => '© :year :company',
        'reason' => [
            'owner' => 'Du fick det här meddelandet eftersom du äger arbetsytan :workspace.',
            'member' => 'Du fick det här meddelandet eftersom du är medlem i :workspace.',
            'former_member' => 'Du fick det här meddelandet eftersom du tidigare var medlem i :workspace.',
            'former_owner' => 'Du fick det här meddelandet eftersom du tidigare ägde arbetsytan :workspace.',
            'digest' => 'Du fick det här meddelandet eftersom du har aktiverat den dagliga sammanfattningen.',
            'assignee' => 'Du fick det här meddelandet eftersom en uppgift i :workspace tilldelades dig.',
            'invitee' => 'Du fick det här meddelandet eftersom :email bjöds in till :workspace.',
            'contact' => 'Du fick det här meddelandet eftersom någon skickade in kontaktformuläret.',
            'account' => 'Du fick det här meddelandet på grund av en begäran på ditt konto hos :company.',
            'onboarding' => 'Du fick det här meddelandet eftersom du skapade en arbetsyta hos :company.',
            'billing_contact' => 'Du fick det här meddelandet eftersom du är faktureringskontakt för :workspace.',
        ],
    ],

    'unsubscribe' => [
        'title' => 'Avsluta prenumeration',
        'heading' => 'Stoppa den dagliga sammanfattningen?',
        'body' => 'Du kommer inte längre att få morgonsammanfattningen med uppgifter till :email. Du kan slå på den igen i aviseringsinställningarna.',
        'confirm' => 'Avsluta prenumeration',
        'done_heading' => 'Prenumerationen är avslutad',
        'done_body' => 'Den dagliga sammanfattningen är avstängd för :email.',
        'settings' => 'Aviseringsinställningar',
    ],

    'trial_ending' => [
        'subject' => 'Din testperiod för Pro avslutas den :date',
        'preheader' => ':workspace pausas då om du inte väljer en plan. Dina poster förblir säkra.',
        'preheader_grandfathered' => ':workspace återgår då till sin Cloud Free-plan. Dina poster förblir säkra.',
        'heading' => 'Pro för :workspace avslutas den :date',
        'ends_at' => 'Din testperiod för Pro avslutas :datetime (:zone-tid).',
        'pauses' => 'Därefter pausas :workspace tills du väljer en plan.',
        'connected' => 'Claude, ChatGPT och andra AI-assistenter eller API-integrationer anslutna till :workspace förlorar åtkomsten samtidigt.',
        'kept' => 'Om ingen loggar in under 60 dagar efter det tar vi bort arbetsytan och dess poster.',
        'keeps' => 'Din första Pro-betalning låser upp alla AI-modeller och :credits månadskrediter. Ett fast pris täcker hela arbetsytan.',
        'grandfathered' => 'Om du inte gör något återgår :workspace till sin befintliga Cloud Free-plan. Dina data förblir orörda.',
        'cta' => 'Välj en plan',
        'questions' => 'Frågor? Svara på det här mejlet.',
    ],

    'trial_usage' => [
        'so_far' => 'Hittills har ditt team :parts.',
        'during' => 'Under testperioden har ditt team :parts.',
        'records' => 'lagt till :count post|lagt till :count poster',
        'questions' => 'ställt :count fråga till Rela|ställt :count frågor till Rela',
        'both' => ':records och :questions',
    ],

    'pro_ended' => [
        'trial_ended' => [
            'subject' => 'Din testperiod för Pro i :workspace har löpt ut',
            'heading' => 'Din testperiod för Pro i :workspace har löpt ut',
            'preheader' => 'Dina poster är säkra. Välj en plan eller förläng testperioden med :days dagar.',
        ],
        'extension_ended' => [
            'subject' => 'Din förlängda testperiod för :workspace har löpt ut',
            'heading' => 'Din förlängda testperiod för :workspace har löpt ut',
            'preheader' => 'Dina poster är säkra. Välj en plan för att fortsätta där du slutade.',
        ],
        'subscription_ended' => [
            'subject' => 'Din Cloud-prenumeration har avslutats',
            'heading' => 'Cloud-åtkomsten för :workspace har avslutats',
        ],
        'managed_ended' => [
            'subject' => 'Din plan :plan har avslutats',
            'heading' => ':plan för :workspace har avslutats',
            'preheader' => 'Dina poster är säkra. Kontakta oss för att återuppta :plan.',
            'grandfathered' => ':workspace är tillbaka på sin befintliga Cloud Free-plan. Dina data är orörda.',
            'restore' => 'Kontakta oss för att återuppta :plan. Dina poster ligger kvar som de är.',
            'cta' => 'Kontakta oss',
            'mailbox_sync_paused' => 'E-post- och kalendersynkronisering är också pausad och återupptas när :plan startar igen.',
        ],
        'trial_paused' => ':workspace är pausad. Dina poster är säkra.',
        'kept' => 'Om ingen loggar in tar vi bort :workspace den :date. Välj en plan innan dess för att behålla den.',
        'extend' => 'Behöver du mer tid? [Förläng din testperiod med :days dagar](:url) från faktureringssidan. Du kan göra detta en gång.',
        'preheader' => 'Dina poster är säkra. Prenumerera för att öppna arbetsytan igen.',
        'preheader_grandfathered' => 'Din arbetsyta är tillbaka på sin Cloud Free-plan.',
        'paused' => 'Cloud-åtkomsten till :workspace är nu pausad. Dina poster är säkra och inget har tagits bort.',
        'mailbox_sync_paused' => 'E-post- och kalendersynkronisering är också pausad och återupptas när du prenumererar.',
        'restore' => 'Prenumerera på en Cloud-plan för att återöppna appen, REST API, MCP-servern och AI-assistenten precis där du slutade.',
        'grandfathered' => ':workspace är tillbaka på sin befintliga Cloud Free-plan. Dina data är orörda och du kan prenumerera igen när som helst.',
        'cta' => 'Välj en plan',
        'cta_grandfathered' => 'Välj en plan',
    ],

    'managed_plan_invoice' => [
        'subject' => 'Din faktura för :plan från Relaticle',
        'preheader' => 'Din årsfaktura för :plan i :workspace är klar',
        'heading' => 'Din faktura för :plan är klar',
        'line' => 'Din årsfaktura för :plan i :workspace är på :amount, med förfallodatum :date. Planen aktiveras när den är betald.',
        'line_without_due' => 'Din årsfaktura för :plan i :workspace är på :amount. Planen aktiveras när den är betald.',
        'cta' => 'Visa och betala fakturan',
    ],

    'setup_nudge' => [
        'subject' => 'Din arbetsyta väntar',
        'preheader' => 'Ett steg får igång :workspace: :step',
        'heading' => ':name, :workspace är redo för dina egna poster',
        'step' => 'Nästa steg: :step.',
        'cta' => 'Fortsätt i :assistant',
    ],

    'task_assigned' => [
        'subject' => 'Ny uppgift: :title',
        'preheader' => 'Tilldelad dig i :workspace',
        'preheader_without_workspace' => 'En uppgift har tilldelats dig',
        'heading' => 'Du har en ny uppgift',
        'workspace_label' => 'Arbetsyta',
        'cta' => 'Visa uppgift',
    ],

    'task_digest' => [
        'subject_both' => '[:workspace] :overdue försenade, :due förfaller idag, :date',
        'subject_overdue' => '[:workspace] :count försenad uppgift, :date|[:workspace] :count försenade uppgifter, :date',
        'subject_due' => '[:workspace] :count uppgift förfaller idag, :date|[:workspace] :count uppgifter förfaller idag, :date',
        'preheader_more' => ':tasks och :count till',
        'heading' => 'God morgon, :name',
        'summary' => 'Du har :tasks i :workspace.',
        'summary_both' => 'Du har :overdue och :due i :workspace.',
        'open_hint' => 'Välj en uppgift för att öppna den i :workspace.',
        'summary_overdue' => ':count försenad uppgift|:count försenade uppgifter',
        'summary_due' => ':count uppgift som förfaller idag|:count uppgifter som förfaller idag',
        'overdue' => 'Försenade',
        'due_today' => 'Förfaller idag',
        'due_overdue' => ':date (Försenad)',
        'due_today_chip' => 'Förfaller idag',
        'more_records' => '+:count',
        'more_tasks' => 'Visa :count uppgift till|Visa :count uppgifter till',
        'cta' => 'Öppna mina uppgifter',
    ],

    'workspace_invitation' => [
        'subject' => ':inviter bjöd in dig till :workspace',
        'subject_without_inviter' => 'Du har bjudits in till :workspace',
        'preheader' => 'Gå med i :workspace i Relaticle som :role',
        'heading' => 'Gå med i :workspace',
        'line_with_inviter' => ':inviter bjöd in dig till arbetsytan :workspace i Relaticle med behörigheten :role.',
        'line' => 'Du har bjudits in till arbetsytan :workspace i Relaticle med behörigheten :role.',
        'expiry' => 'Den här inbjudan går ut :expiry.',
        'ignore' => 'Väntade du dig inte detta? Ignorera det här mejlet.',
        'cta' => 'Acceptera inbjudan',
    ],

    'workspace_deletion_scheduled' => [
        'subject' => ':workspace är schemalagd för borttagning',
        'preheader' => 'Tas bort den :date. Avbryt när som helst innan dess',
        'heading' => ':workspace tas bort den :date',
        'removes' => 'Personer, företag, uppgifter, affärsmöjligheter, anteckningar och alla andra poster i :workspace raderas efter det datumet.',
        'cancel' => 'Du kan avbryta i arbetsytans inställningar när som helst innan dess.',
        'cta' => 'Avbryt borttagning',
    ],

    'workspace_deletion_reminder' => [
        'subject' => ':workspace tas bort om :days dag|:workspace tas bort om :days dagar',
        'preheader' => 'Sista påminnelsen före :date',
        'heading' => ':days dag tills :workspace tas bort|:days dagar tills :workspace tas bort',
        'final' => 'Det här är den sista påminnelsen. Allt i :workspace raderas efter den :date.',
        'cancel' => 'Du kan avbryta i arbetsytans inställningar när som helst innan dess.',
        'cta' => 'Avbryt borttagning',
    ],

    'workspace_deletion_cancelled' => [
        'subject' => 'Borttagningen av :workspace avbröts',
        'preheader' => 'Dina data är säkra',
        'heading' => ':workspace blir kvar',
        'body' => 'Den schemalagda borttagningen av :workspace har avbrutits. Inget har tagits bort.',
        'cta' => 'Öppna :workspace',
    ],

    'workspace_member_removed' => [
        'subject' => 'Du har tagits bort från :workspace',
        'preheader' => 'Du har inte längre åtkomst till den här arbetsytan',
        'heading' => 'Du har tagits bort från :workspace',
        'body' => 'Din åtkomst till :workspace och dess poster har upphört. Dina andra arbetsytor påverkas inte.',
        'cta' => 'Öppna Relaticle',
    ],

    'account_deletion_scheduled' => [
        'subject' => 'Ditt konto är schemalagt för borttagning',
        'preheader' => 'Tas bort den :date. Logga in för att avbryta',
        'heading' => 'Ditt konto tas bort den :date',
        'removes' => 'Din profil och alla arbetsytor som du äger raderas efter det datumet.',
        'cancel' => 'Har du ångrat dig? Logga in innan dess så avbryts borttagningen.',
        'cta' => 'Behåll mitt konto',
    ],

    'account_deletion_reminder' => [
        'subject' => 'Ditt konto tas bort om :days dag|Ditt konto tas bort om :days dagar',
        'preheader' => 'Sista påminnelsen före :date',
        'heading' => ':days dag tills ditt konto tas bort|:days dagar tills ditt konto tas bort',
        'final' => 'Det här är den sista påminnelsen. Ditt konto och dess data raderas efter den :date.',
        'cancel' => 'Logga in innan dess så avbryts borttagningen.',
        'cta' => 'Behåll mitt konto',
    ],

    'account_deletion_cancelled' => [
        'subject' => 'Ditt konto blir kvar',
        'preheader' => 'Borttagning avbruten, data orörda',
        'heading' => 'Välkommen tillbaka, :name',
        'body' => 'Den schemalagda borttagningen av ditt konto har avbrutits. Inget har tagits bort.',
        'cta' => 'Öppna Relaticle',
    ],

    'verify_email' => [
        'subject' => 'Verifiera din e-postadress',
        'preheader' => 'Ett klick slutför registreringen',
        'heading' => 'Verifiera din e-postadress',
        'body' => 'Bekräfta den här adressen för att slutföra konfigurationen av ditt konto i Relaticle. Länken går ut om :count minuter.',
        'ignore' => 'Har du inte skapat något konto? Ignorera det här mejlet.',
        'cta' => 'Verifiera e-post',
    ],

    'verify_email_change' => [
        'subject' => 'Bekräfta din nya e-postadress',
        'preheader' => 'Bekräfta :email för att slutföra ändringen',
        'heading' => 'Bekräfta :email',
        'body' => 'Du bad om att få använda :email för ditt konto hos :company. Bekräfta adressen för att slutföra ändringen. Länken går ut om :count minuter.',
        'ignore' => 'Har du inte begärt detta? Ignorera det här mejlet så behålls din nuvarande adress.',
        'cta' => 'Bekräfta ny e-post',
    ],

    'email_code' => [
        'expires' => 'Koden går ut om :count minuter.',
        'browser_hint' => 'Ange koden i den webbläsarflik där du började.',
        'latest_only' => 'Endast den senaste koden du begärde fungerar.',
        'unsolicited' => 'Har du inte begärt detta? Då kan du ignorera det här mejlet.',
        'purposes' => [
            'signup' => [
                'subject' => 'Din registreringskod för Relaticle',
                'preheader' => 'Använd den här koden för att slutföra skapandet av ditt konto',
                'heading' => 'Bekräfta din e-postadress',
                'body' => 'Ange den här koden för att slutföra skapandet av ditt konto i Relaticle.',
            ],
            'verify_email' => [
                'subject' => 'Din verifieringskod för Relaticle',
                'preheader' => 'Använd den här koden för att verifiera din e-postadress',
                'heading' => 'Bekräfta din e-postadress',
                'body' => 'Ange den här koden för att verifiera e-postadressen för ditt konto i Relaticle.',
            ],
            'sign_in' => [
                'subject' => 'Din inloggningskod för Relaticle',
                'preheader' => 'Använd den här koden för att logga in',
                'heading' => 'Bekräfta att det är du',
                'body' => 'Ange den här koden för att logga in på ditt konto i Relaticle.',
            ],
            'confirm_identity' => [
                'subject' => 'Din bekräftelsekod för Relaticle',
                'preheader' => 'Använd den här koden för att fortsätta',
                'heading' => 'Bekräfta din identitet',
                'body' => 'Ange den här koden för att fortsätta på ditt konto i Relaticle.',
            ],
            'change_email' => [
                'subject' => 'Din kod för e-poständring i Relaticle',
                'preheader' => 'Använd den här koden för att bekräfta din nya e-postadress',
                'heading' => 'Bekräfta din nya e-postadress',
                'body' => 'Ange den här koden för att slutföra ändringen av e-postadress för ditt konto i Relaticle.',
            ],
            'enable_email_sign_in' => [
                'subject' => 'Din kod för e-postinloggning i Relaticle',
                'preheader' => 'Använd den här koden för att aktivera inloggning med e-post',
                'heading' => 'Bekräfta din e-postadress',
                'body' => 'Ange den här koden för att aktivera inloggning med e-post för ditt konto i Relaticle.',
            ],
        ],
    ],

    'email_change_notice' => [
        'subject' => 'Ändring av e-postadress begärd',
        'preheader' => 'Var det du? Blockera ändringen annars',
        'heading' => 'Någon bad om att ändra din e-postadress till :email',
        'body' => 'Någon som var inloggad på ditt konto bad om att ändra dess e-postadress. När :email har bekräftats blir det adressen på ditt konto.',
        'block' => 'Om detta inte var du, blockera ändringen nu, logga ut från andra sessioner och byt lösenord.',
        'cta' => 'Blockera ändringen',
    ],

    'reset_password' => [
        'subject' => 'Återställ ditt lösenord',
        'preheader' => 'Den här länken går ut om :count minuter',
        'heading' => 'Återställ ditt lösenord',
        'body' => 'Välj ett nytt lösenord för ditt konto i Relaticle. Länken går ut om :count minuter.',
        'ignore' => 'Har du inte begärt en återställning? Ignorera det här mejlet så behålls ditt nuvarande lösenord.',
        'cta' => 'Återställ lösenord',
    ],
];
