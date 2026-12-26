<?php

declare(strict_types=1);

return [
    'form' => [
        'workspace_name' => [
            'label' => 'Namn på arbetsyta',
        ],
        'workspace_slug' => [
            'label' => 'URL-slug för arbetsyta',
            'helper_text' => 'Endast gemener, siffror och bindestreck.',
        ],
        'emails' => [
            'label' => 'E-postadresser',
            'placeholder' => 'namn@foretag.se, kollega@foretag.se',
            'helper' => 'Separera flera adresser med kommatecken, mellanslag eller ny rad.',
        ],
        'invite_as' => [
            'label' => 'Bjud in som',
        ],
        'role' => [
            'label' => 'Roll',
        ],
        'workspace_logo' => [
            'label' => 'Logotyp för arbetsyta',
        ],
        'web_search' => [
            'label' => 'Låt :assistant söka på webben',
            'helper_text' => 'Sökfrågor skickas till AI-leverantörens webbsökning.',
            'unavailable' => 'Ingen modell i den här installationen kan söka på webben.',
        ],
    ],

    'sections' => [
        'update_workspace_name' => [
            'title' => 'Namn på arbetsyta',
            'description' => 'Arbetsytans namn och ägarinformation.',
            'read_only' => 'Endast ägaren av arbetsytan kan ändra namn och URL.',
        ],
        'update_workspace_logo' => [
            'title' => 'Logotyp för arbetsyta',
            'description' => 'Din logotyp visas i arbetsyteväljaren, i inbjudningar och på inbjudningssidan.',
            'read_only' => 'Endast ägaren av arbetsytan kan ändra logotypen.',
        ],
        'assistant' => [
            'description' => 'Välj vad :assistant, den inbyggda AI-assistenten, får göra för medlemmar i den här arbetsytan.',
        ],
        'invite_people' => [
            'description' => 'Varje person får ett mejl med en länk för att gå med i :workspace.',
        ],
        'add_workspace_member' => [
            'title' => 'Bjud in personer',
            'description' => 'Bjud in personer via e-post. Varje person får en egen inbjudan.',
        ],
        'workspace_members' => [
            'title' => 'Medlemmar',
            'description' => 'Alla med åtkomst till den här arbetsytan, inklusive personer som ännu inte har tackat ja.',
        ],
        'delete_workspace' => [
            'title' => 'Ta bort arbetsyta',
            'description' => 'Schemalägg den här arbetsytan för borttagning.',
            'notice' => 'Om du tar bort den här arbetsytan schemaläggs den för permanent radering efter en ångerperiod på :days dagar. Du kan avbryta borttagningen när som helst innan dess. Efter ångerperioden tas alla resurser och data bort permanent.',
            'scheduled_notice' => 'Den här arbetsytan är schemalagd för borttagning den :date.',
        ],
        'leave_workspace' => [
            'title' => 'Lämna arbetsyta',
            'description' => 'Du förlorar åtkomsten till den här arbetsytan tills någon bjuder in dig igen.',
        ],
    ],

    'actions' => [
        'save' => 'Spara',
        'invite_people' => 'Bjud in medlemmar',
        'send_invitations' => 'Skicka inbjudningar',
        'close' => 'Stäng',
        'update_workspace_role' => 'Byt roll',
        'compare_roles' => 'Jämför roller',
        'compare_roles_help_link' => 'Läs hela översikten',
        'remove_workspace_member' => 'Ta bort',
        'leave_workspace' => 'Lämna',
        'leave_this_workspace' => 'Lämna arbetsyta',
        'resend_workspace_invitation' => 'Skicka igen',
        'revoke_workspace_invitation' => 'Återkalla',
        'delete_workspace' => 'Ta bort arbetsyta',
        'cancel_deletion' => 'Avbryt borttagning',
    ],

    'notifications' => [
        'workspace_deletion_cancelled' => [
            'success' => 'Borttagning av arbetsyta avbruten',
        ],
        'workspace_deletion_scheduled' => [
            'success' => 'Arbetsytan är schemalagd för borttagning den :date',
        ],
        'workspace_invitation_sent' => [
            'success' => 'Inbjudan skickad.',
            'success_many' => ':count inbjudningar skickade.',
        ],
        'workspace_invitation_revoked' => [
            'success' => 'Inbjudan återkallad.',
        ],
        'workspace_member_removed' => [
            'success' => 'Du har tagit bort den här medlemmen.',
        ],
        'leave_workspace' => [
            'success' => 'Du har lämnat arbetsytan.',
        ],
        'permission_denied' => [
            'cannot_promote_to_admin' => 'Endast ägaren av arbetsytan kan ge eller återkalla administratörsbehörighet.',
            'cannot_remove_workspace_member' => 'Du har inte behörighet att ta bort den här medlemmen.',
            'cannot_delete_workspace' => 'Du har inte behörighet att ta bort den här arbetsytan.',
            'cannot_cancel_workspace_deletion' => 'Du har inte behörighet att avbryta borttagningen av den här arbetsytan.',
        ],
        'role_updated' => [
            'success' => 'Rollen uppdaterades.',
        ],
        'resend_throttled' => 'Vänta :seconds sekunder innan du skickar igen.',
        'some_invites_failed' => [
            'title' => 'Vissa inbjudningar kunde inte skickas',
            'not_sent_limit' => 'inte skickad, inbjudningsgränsen har nåtts',
        ],
        'invite_rate_limited' => [
            'title' => 'För många inbjudningar skickade',
            'body' => 'Vänta :time innan du skickar fler inbjudningar.',
        ],
    ],

    'validation' => [
        'slug_too_short' => ':attribute måste vara minst 3 tecken.',
        'slug_format' => ':attribute får endast innehålla gemener, siffror och bindestreck.',
        'slug_reserved' => ':attribute är reserverat och kan inte användas.',
        'email_already_invited' => 'Den här användaren har redan bjudits in till arbetsytan.',
        'email_already_member' => 'Den här användaren tillhör redan arbetsytan.',
        'only_owner_promotes_admins' => 'Endast ägaren av arbetsytan kan tilldela rollen Administratör.',
        'no_valid_emails' => 'Ange minst en e-postadress.',
        'too_many_invites' => 'Du kan bjuda in högst :max personer åt gången.',
        'managed_plan_before_deleting' => 'Den här arbetsytan ligger på en plan som faktureras av Relaticle. Kontakta oss för att avsluta planen innan du tar bort arbetsytan.',
        'managed_plan_before_deleting_account' => 'Dessa arbetsytor ligger på en plan som faktureras av Relaticle: :workspaces. Kontakta oss för att avsluta planen innan du tar bort ditt konto.',
        'remove_members_before_deleting' => 'Ta bort alla medlemmar från dessa arbetsytor, eller ta bort arbetsytorna, innan du tar bort ditt konto: :workspaces',
        'workspace_scheduled_for_deletion' => 'Den här arbetsytan är schemalagd för borttagning. Avbryt borttagningen för att kunna bjuda in personer.',
    ],

    'modals' => [
        'update_workspace_role' => [
            'description' => ':name (:email)',
        ],
        'leave_workspace' => [
            'notice' => 'Vill du lämna den här arbetsytan?',
            'mailbox_notice' => 'Du förlorar åtkomsten till den här arbetsytan. Eventuella brevlådor du har anslutit här kopplas bort och deras e-post döljs för ditt team.',
        ],
        'remove_workspace_member' => [
            'mailbox_notice' => ':name förlorar åtkomsten till den här arbetsytan. Eventuella brevlådor personen har anslutit här kopplas bort och deras e-post döljs för alla.',
        ],
        'delete_workspace' => [
            'notice' => 'Detta schemalägger arbetsytan för borttagning. Du har :days dagar på dig att avbryta innan all data raderas permanent.',
        ],
        'cancel_deletion' => [
            'heading' => 'Avbryta borttagning av arbetsyta?',
            'notice' => 'Arbetsytan och all dess data kommer att behållas.',
        ],
    ],

    'edit_workspace' => 'Inställningar för arbetsyta',

    'custom_attribute_types' => [
        'domain' => 'Domän',
    ],

    'tabs' => [
        'general' => 'Allmänt',
        'members' => 'Medlemmar',
        'custom_attributes' => 'Anpassade attribut',
        'email' => 'E-post och kalender',
        'import_history' => 'Importhistorik',
        'activity' => 'Aktivitet',
        'billing' => 'Fakturering',
    ],

    'activity' => [
        'system' => 'System',
        'former_member' => 'Tidigare medlem',
        'search_placeholder' => 'Sök på postnamn',
        'record_destroyed' => 'Den här posten har tagits bort permanent.',
        'yes' => 'Ja',
        'no' => 'Nej',
        'outcome' => [
            'created' => 'skapade :subject',
            'deleted' => 'tog bort :subject',
            'restored' => 'återställde :subject',
            'other' => 'gjorde en ändring på :subject',
        ],
        'subjects' => [
            'company' => 'ett företag',
            'people' => 'en person',
            'opportunity' => 'en affärsmöjlighet',
            'task' => 'en uppgift',
            'note' => 'en anteckning',
        ],
        'columns' => [
            'created_at' => 'När',
            'causer' => 'Vem',
            'source' => 'Källa',
            'event' => 'Åtgärd',
            'subject_type' => 'Typ',
            'record' => 'Post',
            'changes' => 'Ändringar',
        ],
        'filters' => [
            'event' => 'Åtgärd',
            'subject_type' => 'Typ',
            'causer' => 'Vem',
            'source' => 'Källa',
            'from' => 'Från',
            'until' => 'Till',
        ],
        'events' => [
            'created' => 'Skapad',
            'updated' => 'Uppdaterad',
            'deleted' => 'Borttagen',
            'restored' => 'Återställd',
            'imported' => 'Importerad',
            'import_failed' => 'Import misslyckades',
        ],
        'types' => [
            'company' => 'Företag',
            'people' => 'Person',
            'opportunity' => 'Affärsmöjlighet',
            'task' => 'Uppgift',
            'note' => 'Anteckning',
            'custom_attribute' => 'Anpassat attribut',
            'custom_attribute_option' => 'Alternativ för anpassat attribut',
            'import' => 'Import',
        ],
        'import_counts' => [
            'created' => ':count skapat',
            'updated' => ':count uppdaterat',
            'skipped' => ':count överhoppat',
            'failed' => ':count misslyckades',
        ],
        'via_import' => 'Via importen :file',
        'via_source' => 'Via :source',
        'empty' => [
            'heading' => 'Ingen aktivitet ännu',
            'description' => 'Ändringar som dina medlemmar gör på poster visas här.',
        ],
        'changes_modal' => [
            'trigger' => 'Visa alla ändringar',
            'trigger_full' => 'Visa fullständig ändring',
            'close' => 'Stäng',
        ],
        'full_change' => [
            'show' => 'Visa fullständig text',
            'hide' => 'Dölj fullständig text',
            'before' => 'Före',
            'after' => 'Efter',
        ],
        'no_results' => [
            'heading' => 'Inget matchar dessa filter',
            'description' => 'Prova ett annat sökord eller utöka datumintervallet.',
            'action' => 'Rensa filter',
        ],
    ],

    'roles' => [
        'unknown' => 'Okänd',
        'owner' => [
            'label' => 'Ägare',
            'plural' => 'ägare',
        ],
        'admin' => [
            'label' => 'Administratör',
            'plural' => 'administratörer',
            'description' => 'Hanterar medlemmar, anpassade attribut och e-postinställningar. Kan ta bort poster permanent',
        ],
        'member' => [
            'label' => 'Medlem',
            'plural' => 'medlemmar',
            'description' => 'Skapar och redigerar poster och flyttar dem till papperskorgen',
        ],
        'viewer' => [
            'label' => 'Läsare',
            'plural' => 'läsare',
            'description' => 'Läser allt utan att ändra något',
        ],
    ],

    'capabilities' => [
        'records' => [
            'view' => ['label' => 'Visa poster'],
            'create' => ['label' => 'Skapa poster'],
            'update' => ['label' => 'Uppdatera poster'],
            'delete' => ['label' => 'Ta bort och återställa poster'],
            'force_delete' => ['label' => 'Ta bort poster permanent'],
        ],
        'data' => [
            'import' => ['label' => 'Importera data'],
            'export' => ['label' => 'Exportera data'],
        ],
        'members' => [
            'manage' => ['label' => 'Bjuda in, ta bort och ändra medlemsroller'],
            'promote_admin' => ['label' => 'Befordra någon till Administratör'],
        ],
        'fields' => [
            'manage' => ['label' => 'Hantera anpassade attribut'],
        ],
        'billing' => [
            'manage' => ['label' => 'Hantera fakturering'],
        ],
        'workspace' => [
            'manage' => ['label' => 'Byta namn på eller ta bort arbetsytan'],
        ],
        'email' => [
            'manage' => ['label' => 'Hantera arbetsytans e-postinställningar'],
            'agent_send' => ['label' => 'Skicka e-post via en AI-assistent'],
        ],
        'activity' => [
            'view' => ['label' => 'Visa aktivitetsloggen'],
        ],
    ],

    'role_matrix' => [
        'capability_column' => 'Behörighet',
        'granted' => 'Ingår',
        'not_granted' => 'Ingår inte',
        'opens_in_new_tab' => '(öppnas i en ny flik)',
    ],

    'table' => [
        'user' => 'Användare',
        'role' => 'Roll',
        'status' => 'Status',
        'search_placeholder' => 'Sök på namn eller e-post',
        'invite_pending' => 'Inbjudan väntar',
        'invite_expired' => 'Inbjudan har gått ut',
        'expires_in' => 'Går ut om :time',
        'expired_ago' => 'Gick ut för :time sedan',
        'expired' => 'Utgången',
        'no_results' => [
            'heading' => 'Ingen matchar sökningen',
            'description' => 'Prova en del av ett namn eller e-postadressen du bjöd in.',
        ],
    ],

    'invitation' => [
        'joining_as' => 'Går med som',
        'members' => '{1} 1 person finns redan i den här arbetsytan|[2,*] :count personer finns redan i den här arbetsytan',
    ],

    'deletion_banner' => [
        'message' => 'Den här arbetsytan kommer att tas bort permanent den :date.',
    ],

    'pending_for_user' => [
        'decline' => 'Avböj',
        'declined' => 'Inbjudan avböjd.',
    ],

    'accept' => [
        'joined' => 'Du har gått med i :workspace.',
        'already_member' => 'Du är redan medlem i :workspace.',
        'no_longer_valid' => 'Inbjudan är inte längre giltig. Den kan ha återkallats eller gått ut.',
        'email_unverified' => 'Verifiera din e-postadress innan du går med i en arbetsyta.',
        'account_deleting' => 'Du kan inte acceptera inbjudningar medan ditt konto är schemalagt för borttagning.',
        'workspace_deleting' => 'Den här arbetsytan är schemalagd för borttagning och tar inte emot nya medlemmar.',
        'deleting' => [
            'heading' => ':workspace tar inte emot nya medlemmar',
            'body' => 'Den här arbetsytan är schemalagd för borttagning. Be personen som bjöd in dig att avbryta borttagningen och öppna sedan inbjudan igen.',
            'action' => 'Gå till min arbetsyta',
        ],
        'ready' => [
            'heading' => 'Gå med i :workspace',
            'body_with_inviter' => ':inviter bjöd in dig att gå med i :workspace med behörigheten :role.',
            'body' => 'Du har bjudits in att gå med i :workspace med behörigheten :role.',
            'action' => 'Gå med i :workspace',
            'decline' => 'Inte nu',
        ],
        'wrong_account' => [
            'heading' => 'Den här inbjudan gäller ett annat konto',
            'body' => 'Den här inbjudan skickades till :invited, men du är inloggad som :current.',
            'switch' => 'Logga ut och byt konto',
            'stay' => 'Gå till min arbetsyta',
        ],
        'expired' => [
            'heading' => 'Inbjudan är inte längre giltig',
            'body' => 'Den här inbjudan har gått ut, har redan använts eller har ersatts av en nyare.',
            'action' => 'Gå till min arbetsyta',
        ],
    ],
];
