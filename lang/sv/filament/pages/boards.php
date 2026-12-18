<?php

declare(strict_types=1);

return [
    'view_switcher' => [
        'board' => 'Tavla',
        'cards' => 'Kort',
        'opportunity_board' => 'Pipeline',
    ],

    'stage_order_failed' => 'Det gick inte att spara stegordningen.',

    'view_settings' => [
        'panel' => 'Inställningar för tavelvy',
        'stage_actions' => 'Åtgärder för :stage',
        'grouped_by' => 'Grupperat efter',
        'lanes' => 'Banor',
        'no_lanes' => 'Inga banor',
        'no_lanes_short' => 'Inga',
        'visible_columns' => 'Synliga kolumner',
        'show_column' => 'Visa :column',
        'last_column' => 'En kolumn förblir synlig.',
        'no_value_column' => 'Inget :attribute',
        'show_labels' => 'Visa attributetiketter',
        'hide_empty' => 'Dölj tomma attribut',
        'card_actions' => 'Alternativ för synliga attribut',
        'reset_cards' => 'Återställ standard',
        'cards_restored' => 'Standardattribut för kort återställdes',
        'undo' => 'Ångra',
        'visible_attributes' => 'Synliga attribut',
        'attribute_actions' => 'Åtgärder för :attribute',
        'remove_attribute' => 'Ta bort från kort',
        'attribute_created_off_card' => ':name skapades. Den här typen av attribut visas inte på kort.',
        'columns_grouped_by_created' => ':name skapades. Kolumnerna grupperas nu efter det.',
        'add_attribute' => 'Lägg till attribut i vyn',
        'search_attributes' => 'Sök attribut för :entity…',
        'all_attributes_shown' => 'Alla attribut finns redan på kortet',
        'no_attribute_matches' => 'Inget attribut matchar',
    ],

    'card_attributes' => [
        'created_by' => 'Skapad av :name',
        'created_at' => 'Skapad :date',
        'updated_at' => 'Uppdaterad :date',
        'created_and_updated' => 'Skapad och uppdaterad :date',
        'description' => 'Beskrivning',
        'checklist' => 'Checklista',
        'empty' => 'Tom',
    ],

    'stage_menu' => [
        'nouns' => [
            'stage' => 'steg',
            'status' => 'status',
            'option' => 'alternativ',
        ],
        'add' => 'Lägg till :noun',
        'add_placeholder' => 'Namn på :noun',
        'name_taken' => '":name" finns redan som :noun.',
        'collapse' => 'Fäll ihop :noun',
        'hide' => 'Dölj :noun',
        'name' => 'Namn på :noun',
        'color' => 'Ändra färg för :noun',
        'set_color' => 'Sätt färg till :color',
        'confetti' => 'Konfetti',
        'confetti_label' => 'Skjut konfetti när ett kort flyttas till :noun',
        'last_visible' => 'Minst en kolumn måste vara synlig (:noun). Visa en annan innan du döljer den här.',
        'delete' => 'Ta bort :noun',
        'delete_heading' => 'Ta bort ":name"?',
        'delete_body' => '{1} :count :records kommer att sakna :attribute. Den visas i kolumnen :column när den är påslagen i vyinställningarna.|[2,*] :count :records kommer att sakna :attribute. De visas i kolumnen :column när den är påslagen i vyinställningarna.',
        'changed' => 'Listan för :noun ändrades medan du redigerade. Ladda om tavlan och försök igen.',
        'delete_confirm' => 'Ta bort',
        'delete_only' => 'En tavla behöver minst en kolumn för :noun. Lägg till en till innan du tar bort den här.',
        'delete_last_visible' => 'Minst en kolumn måste vara synlig (:noun). Visa en annan innan du tar bort den här.',
        'records' => [
            'opportunity' => 'affärsmöjlighet|affärsmöjligheter',
            'task' => 'uppgift|uppgifter',
        ],
    ],

    'layout' => [
        'columns' => 'Kolumner',
        'card_size' => 'Kortstorlek',
        'columns_collapsed' => 'Ihopfällda kolumner',
        'columns_expanded' => 'Expanderade kolumner',
        'compact' => 'Kompakta kort',
        'full' => 'Fullständiga kort',
    ],

    'move_denied' => 'Du har inte behörighet att flytta det här kortet.',

    'sorted_no_reorder' => 'Korten är sorterade efter :field. Rensa sorteringen för att ordna dem manuellt.',

    'move_to' => [
        'label' => 'Flytta till',
        'moved' => 'Flyttad till :column',
    ],

    'opportunities' => [
        'title' => 'Affärsmöjligheter',
        'actions' => [
            'add' => 'Lägg till affärsmöjlighet',
            'edit' => 'Redigera',
            'delete' => 'Ta bort',
        ],
        'form' => [
            'name_placeholder' => 'Ange namn på affärsmöjlighet',
        ],
        'badges' => [
            'today' => 'Avslutas idag',
            'tomorrow' => 'Avslutas imorgon',
            'overdue' => 'Förfallen :date',
        ],
        'groupings' => [
            'company' => 'Företag',
            'no_company' => 'Inget företag',
        ],
    ],

    'tasks' => [
        'title' => 'Uppgifter',
        'actions' => [
            'add' => 'Lägg till uppgift',
            'edit' => 'Redigera',
            'delete' => 'Ta bort',
        ],
        'badges' => [
            'today' => 'Förfaller idag',
            'tomorrow' => 'Förfaller imorgon',
            'overdue' => 'Försenad :date',
        ],
        'groupings' => [
            'assignee' => 'Tilldelad',
            'unassigned' => 'Otilldelad',
        ],
        'checklist_progress' => 'Checklistans förlopp',
        'checklist_progress_tooltip' => '{1} :checked av :total punkt klar|[2,*] :checked av :total punkter klara',
    ],
];
