<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Every seeded label in every shipped locale, since a workspace keeps the names it was created in.
    /** @var array<string, array<string, array<string, string>>> */
    private const array CATEGORIES = [
        'task' => [
            'status' => [
                'To do' => 'unstarted',
                'In progress' => 'started',
                'Done' => 'completed',
                'Zu erledigen' => 'unstarted',
                'In Bearbeitung' => 'started',
                'Erledigt' => 'completed',
                'Por hacer' => 'unstarted',
                'En curso' => 'started',
                'Hecha' => 'completed',
                'À faire' => 'unstarted',
                'En cours' => 'started',
                'Terminé' => 'completed',
                'Da fare' => 'unstarted',
                'In corso' => 'started',
                'Completata' => 'completed',
            ],
        ],
        'opportunity' => [
            'stage' => [
                'Prospecting' => 'unstarted',
                'Qualification' => 'started',
                'Needs Analysis' => 'started',
                'Value Proposition' => 'started',
                'Id. Decision Makers' => 'started',
                'Perception Analysis' => 'started',
                'Proposal/Price Quote' => 'started',
                'Negotiation/Review' => 'started',
                'Closed Won' => 'completed',
                'Closed Lost' => 'cancelled',
                'Onboarding' => 'unstarted',
                'Active' => 'started',
                'Renewal due' => 'started',
                'At risk' => 'started',
                'Renewed' => 'completed',
                'Churned' => 'cancelled',
                'Sourced' => 'unstarted',
                'Applied' => 'started',
                'Screen' => 'started',
                'Interview' => 'started',
                'Offer' => 'started',
                'Hired' => 'completed',
                'Declined' => 'cancelled',
                'Target' => 'unstarted',
                'Intro' => 'started',
                'First meeting' => 'started',
                'Partner meeting' => 'started',
                'Term sheet' => 'started',
                'Closed' => 'completed',
                'Passed' => 'cancelled',
                'Akquise' => 'unstarted',
                'Qualifizierung' => 'started',
                'Bedarfsanalyse' => 'started',
                'Nutzenversprechen' => 'started',
                'Entscheider identifizieren' => 'started',
                'Wahrnehmungsanalyse' => 'started',
                'Angebot/Preisangebot' => 'started',
                'Verhandlung/Prüfung' => 'started',
                'Gewonnen' => 'completed',
                'Verloren' => 'cancelled',
                'Aktiv' => 'started',
                'Verlängerung fällig' => 'started',
                'Gefährdet' => 'started',
                'Verlängert' => 'completed',
                'Abgewandert' => 'cancelled',
                'Gesourct' => 'unstarted',
                'Beworben' => 'started',
                'Vorauswahl' => 'started',
                'Vorstellungsgespräch' => 'started',
                'Angebot' => 'started',
                'Eingestellt' => 'completed',
                'Abgelehnt' => 'cancelled',
                'Zielinvestor' => 'unstarted',
                'Erstkontakt' => 'started',
                'Erstes Treffen' => 'started',
                'Partnertreffen' => 'started',
                'Term Sheet' => 'started',
                'Abgeschlossen' => 'completed',
                'Abgesagt' => 'cancelled',
                'Prospección' => 'unstarted',
                'Calificación' => 'started',
                'Análisis de necesidades' => 'started',
                'Propuesta de valor' => 'started',
                'Id. de decisores' => 'started',
                'Análisis de percepción' => 'started',
                'Propuesta/Cotización' => 'started',
                'Negociación/Revisión' => 'started',
                'Cerrada ganada' => 'completed',
                'Cerrada perdida' => 'cancelled',
                'Incorporación' => 'unstarted',
                'Activo' => 'started',
                'Renovación pendiente' => 'started',
                'En riesgo' => 'started',
                'Renovado' => 'completed',
                'Perdido' => 'cancelled',
                'Identificado' => 'unstarted',
                'Postulado' => 'started',
                'Preselección' => 'started',
                'Entrevista' => 'started',
                'Oferta' => 'started',
                'Contratado' => 'completed',
                'Rechazado' => 'cancelled',
                'Objetivo' => 'unstarted',
                'Presentación' => 'started',
                'Primera reunión' => 'started',
                'Reunión con socios' => 'started',
                'Hoja de términos' => 'started',
                'Cerrado' => 'completed',
                'Descartado' => 'cancelled',
                'Prospection' => 'unstarted',
                'Analyse des besoins' => 'started',
                'Proposition de valeur' => 'started',
                'Id. des décideurs' => 'started',
                'Analyse de la perception' => 'started',
                'Proposition/Devis' => 'started',
                'Négociation/Révision' => 'started',
                'Gagnée' => 'completed',
                'Perdue' => 'cancelled',
                'Intégration' => 'unstarted',
                'Actif' => 'started',
                'Renouvellement à venir' => 'started',
                'À risque' => 'started',
                'Renouvelé' => 'completed',
                'Perdu' => 'cancelled',
                'Identifié' => 'unstarted',
                'Candidature reçue' => 'started',
                'Présélection' => 'started',
                'Entretien' => 'started',
                'Offre' => 'started',
                'Embauché' => 'completed',
                'Refusé' => 'cancelled',
                'Cible' => 'unstarted',
                'Introduction' => 'started',
                'Premier rendez-vous' => 'started',
                'Rendez-vous avec les associés' => 'started',
                'Conclu' => 'completed',
                'Décliné' => 'cancelled',
                'Prospezione' => 'unstarted',
                'Qualificazione' => 'started',
                'Analisi delle esigenze' => 'started',
                'Proposta di valore' => 'started',
                'Identificazione dei decisori' => 'started',
                'Analisi della percezione' => 'started',
                'Proposta/Preventivo' => 'started',
                'Negoziazione/Revisione' => 'started',
                'Chiusa vinta' => 'completed',
                'Chiusa persa' => 'cancelled',
                'Attivo' => 'started',
                'Rinnovo in scadenza' => 'started',
                'A rischio' => 'started',
                'Rinnovato' => 'completed',
                'Perso' => 'cancelled',
                'Individuato' => 'unstarted',
                'Candidatura ricevuta' => 'started',
                'Preselezione' => 'started',
                'Colloquio' => 'started',
                'Offerta' => 'started',
                'Assunto' => 'completed',
                'Rifiutato' => 'cancelled',
                'Da contattare' => 'unstarted',
                'Presentazione' => 'started',
                'Prima riunione' => 'started',
                'Riunione con i partner' => 'started',
                'Chiuso' => 'completed',
                'Non interessato' => 'cancelled',
            ],
        ],
    ];

    public function up(): void
    {
        foreach (self::CATEGORIES as $entityType => $fields) {
            foreach ($fields as $code => $categories) {
                $this->convert($entityType, $code, $categories);
            }
        }
    }

    /**
     * @param  array<string, string>  $categories
     */
    private function convert(string $entityType, string $code, array $categories): void
    {
        DB::table('custom_attributes')
            ->where('entity_type', $entityType)
            ->where('code', $code)
            ->where('type', 'select')
            ->update(['type' => 'status', 'updated_at' => now()]);

        $statusFields = DB::table('custom_attributes')
            ->select('id')
            ->where('entity_type', $entityType)
            ->where('code', $code)
            ->where('type', 'status');

        foreach (array_unique($categories) as $category) {
            DB::table('custom_attribute_options')
                ->whereIn('custom_attribute_id', $statusFields)
                ->whereIn('name', array_keys($categories, $category, true))
                ->whereRaw("(settings::jsonb ->> 'category') is null")
                ->update(['settings' => DB::raw(
                    "(case when jsonb_typeof(settings::jsonb) = 'object' then settings::jsonb else '{}'::jsonb end || jsonb_build_object('category', '{$category}'))::json",
                )]);
        }
    }
};
