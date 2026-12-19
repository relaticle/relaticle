<?php

declare(strict_types=1);

namespace Database\Seeders\Showcase;

use App\Actions\Company\CreateCompany;
use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Note\CreateNote;
use App\Actions\Opportunity\CreateOpportunity;
use App\Actions\People\CreatePeople;
use App\Actions\Task\CreateTask;
use App\Actions\Views\CreateSavedView;
use App\Data\TableStateData;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Jobs\FetchFaviconForCompany;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Database\Seeders\Personas\WorkspaceFixture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\ImportWizard\Models\Import;

// Writes through the app's own actions so records carry the side effects a hand-made one leaves.
// Every run deletes the workspace's records, then writes them again dated from today.
final class ShowcaseFixture implements WorkspaceFixture
{
    private const array OWN_FIELDS = ['customer_tier', 'vat_number', 'lead_source'];

    private const array FIELD_ORDER = [
        'company' => ['domains', 'linkedin', 'icp', 'customer_tier', 'vat_number'],
        'opportunity' => ['amount', 'close_date', 'stage', 'lead_source'],
    ];

    /** @var array<string, User> */
    private array $members = [];

    /** @var array<string, array<string, string>> */
    private array $options = [];

    /** @var array<string, array<string, Model>> */
    private array $records = ['company' => [], 'people' => [], 'opportunity' => []];

    public function __construct(
        private readonly ShowcaseMail $mail,
        private readonly ShowcaseAssistant $assistant,
        private readonly ShowcaseEnrichment $enrichment,
    ) {}

    public function seed(Workspace $workspace): string
    {
        $this->dressMembers($workspace);

        return resolve(CurrentWorkspace::class)->within($workspace, function () use ($workspace): string {
            $this->reset($workspace);
            $this->fields();
            CurrentSource::during(CreationSource::WEB, function (): void {
                $this->companies();
                $this->people();
                $this->opportunities();
                $this->tasks();
                $this->notes();
            });
            $this->savedView($workspace);
            Auth::forgetUser();
            $this->invitation($workspace);

            $missing = $this->logos();
            $enrichment = $this->enrichment->seed($workspace, $this->members['marcus'], $this->records);
            $this->mail->seed($workspace, $this->members);
            $this->assistant->seed($workspace, $this->members, $this->records);

            return implode('. ', array_filter([$missing === 0 ? '' : "{$missing} companies have no logo: set LOGO_FINDER_URL and LOGO_FINDER_KEY", $enrichment]));
        });
    }

    private function dressMembers(Workspace $workspace): void
    {
        foreach (ShowcaseData::MEMBERS as $key => $member) {
            $user = User::query()->where('email', "{$key}@".ShowcaseData::DOMAIN)->firstOrFail();
            $path = User::PROFILE_PHOTO_DIRECTORY."/showcase-{$key}.jpg";
            Storage::disk($user->profilePhotoDisk())->put($path, (string) file_get_contents(__DIR__."/assets/{$member['photo']}"));

            $user->forceFill([
                'name' => $member['name'],
                'profile_photo_path' => $path,
                'timezone' => ShowcaseData::TIMEZONE,
                'current_workspace_id' => $workspace->getKey(),
            ])->save();

            $this->members[$key] = $user;
        }

        if ($workspace->getFirstMediaUrl(Workspace::LOGO_MEDIA_COLLECTION) === '') {
            $workspace->addMedia(__DIR__.'/assets/northwind.png')->preservingOriginal()->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);
        }

        $workspace->forceFill(['activation_checklist_dismissed_at' => now()])->save();
    }

    private function reset(Workspace $workspace): void
    {
        $id = $workspace->getKey();

        $this->mail->reset($workspace);
        $this->assistant->reset($workspace);
        SavedView::query()->where('workspace_id', $id)->delete();
        Import::query()->where('workspace_id', $id)->delete();

        DB::table('taskables')->whereIn('task_id', Task::query()->where('workspace_id', $id)->select('id'))->delete();
        DB::table('noteables')->whereIn('note_id', Note::query()->where('workspace_id', $id)->select('id'))->delete();

        foreach ([Note::class, Task::class, Opportunity::class, People::class, Company::class] as $model) {
            $model::query()->withTrashed()->where('workspace_id', $id)->get()->each->forceDelete();
        }

        CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $id)->whereIn('code', self::OWN_FIELDS)->get()->each->delete();
    }

    private function fields(): void
    {
        $create = resolve(CreateCustomAttribute::class);
        $marcus = $this->members['marcus'];

        $create->execute($marcus, ['entity_type' => 'company', 'type' => 'select', 'name' => 'Customer Tier', 'code' => 'customer_tier', 'options' => [['name' => 'Enterprise'], ['name' => 'Mid-market'], ['name' => 'SMB']]]);
        $create->execute($marcus, ['entity_type' => 'company', 'type' => 'text', 'name' => 'VAT Number', 'code' => 'vat_number']);
        $create->execute($marcus, ['entity_type' => 'opportunity', 'type' => 'select', 'name' => 'Lead Source', 'code' => 'lead_source', 'options' => [['name' => 'Inbound'], ['name' => 'Outbound'], ['name' => 'Referral'], ['name' => 'Partner'], ['name' => 'Event']]]);

        // Settings stores no order for a new attribute, so the list order is the one dragging the rows saves.
        foreach (self::FIELD_ORDER as $entityType => $codes) {
            foreach ($codes as $index => $code) {
                CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $marcus->current_workspace_id)
                    ->where('entity_type', $entityType)->where('code', $code)->update(['sort_order' => $index]);
            }
        }

        $fields = CustomAttribute::query()->withoutGlobalScopes()->with('options')
            ->where('tenant_id', $marcus->current_workspace_id)
            ->whereIn('code', ['customer_tier', 'lead_source', 'stage', 'status', 'priority'])
            ->get();

        foreach ($fields as $field) {
            $this->options[$field->code] = $field->options->pluck('id', 'name')->map(fn (mixed $id): string => (string) $id)->all();
        }
    }

    private function savedView(Workspace $workspace): void
    {
        $columns = array_map(
            fn (string $name): array => ['name' => $name, 'type' => 'column', 'isToggled' => true],
            ['name', 'creator.name', 'custom_attributes.amount', 'custom_attributes.close_date', 'custom_attributes.stage', 'custom_attributes.lead_source'],
        );

        resolve(CreateSavedView::class)->execute($this->members['marcus'], $workspace, CrmEntity::Opportunity, 'Closing in 60 days', new TableStateData(
            columns: $columns,
            filters: ['conditions' => ['match' => 'all', 'rules' => [
                ['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => [$this->option('stage', 'Qualification'), $this->option('stage', 'Proposal/Price Quote')]],
                ['field' => 'custom_attributes.close_date', 'condition' => 'in_the_next', 'value' => ['amount' => 60, 'unit' => 'days']],
                ['field' => 'custom_attributes.amount', 'condition' => 'greater_than', 'value' => 16000],
            ]]],
            perPage: 25,
        ));
    }

    private function option(string $code, string $name): string
    {
        return $this->options[$code][$name] ?? throw new \RuntimeException("No option {$name} on {$code}");
    }

    private function as(string $member): User
    {
        Auth::setUser($this->members[$member]);

        return $this->members[$member];
    }

    private function companies(): void
    {
        foreach (ShowcaseData::COMPANIES as $key => $row) {
            $company = resolve(CreateCompany::class)->execute($this->as($row['owner']), [
                'name' => $row['name'],
                'account_owner_id' => $this->members[$row['owner']]->getKey(),
                'custom_attributes' => array_filter([
                    'domains' => [$row['domain']],
                    'icp' => $row['icp'],
                    'linkedin' => 'www.linkedin.com/company/'.Str::before($row['domain'], '.'),
                    'customer_tier' => $this->option('customer_tier', $row['tier']),
                    'vat_number' => $row['vat'],
                ], fn (mixed $value): bool => $value !== null),
            ]);

            $this->backdate($company, $row['age']);
            $this->records['company'][$key] = $company;
        }
    }

    private function people(): void
    {
        foreach (ShowcaseData::PEOPLE as $key => $row) {
            $person = resolve(CreatePeople::class)->execute($this->as($row['by']), [
                'name' => $row['name'],
                'company_id' => $this->records['company'][$row['company']]->getKey(),
                'custom_attributes' => [
                    'emails' => [self::emailOf($row['name'], ShowcaseData::COMPANIES[$row['company']]['domain'])],
                    'phone_number' => $row['phone'],
                    'job_title' => $row['title'],
                    'linkedin' => 'www.linkedin.com/in/'.Str::slug($row['name']),
                ],
            ]);

            $this->backdate($person, ShowcaseData::COMPANIES[$row['company']]['age'] - 2);
            $this->records['people'][$key] = $person;
        }
    }

    public static function emailOf(string $name, string $domain): string
    {
        return Str::lower(Str::ascii(Str::before($name, ' '))).'@'.$domain;
    }

    private function opportunities(): void
    {
        foreach (ShowcaseData::OPPORTUNITIES as $key => $row) {
            $opportunity = resolve(CreateOpportunity::class)->execute($this->as($row['by']), [
                'name' => $row['name'],
                'company_id' => $this->records['company'][$row['company']]->getKey(),
                'contact_id' => $this->records['people'][$row['contact']]->getKey(),
                'custom_attributes' => [
                    'amount' => $row['amount'],
                    'close_date' => today()->addDays($row['close'])->toDateString(),
                    'stage' => $this->option('stage', $row['stage']),
                    'lead_source' => $this->option('lead_source', $row['source']),
                ],
            ]);

            $this->backdate($opportunity, ShowcaseData::COMPANIES[$row['company']]['age'] - 4);
            $this->records['opportunity'][$key] = $opportunity;
        }
    }

    private function tasks(): void
    {
        foreach (array_reverse(ShowcaseData::TASKS) as $i => $row) {
            $task = resolve(CreateTask::class)->execute($this->as($row['by']), [
                'title' => $row['title'],
                'assignee_ids' => array_map(fn (string $member): string => (string) $this->members[$member]->getKey(), $row['assignees']),
                ...$this->links($row),
                'custom_attributes' => [
                    'description' => "<p>{$row['description']}</p>",
                    'due_date' => today()->addDays($row['due'])->setTime(17, 0)->toDateTimeString(),
                    'status' => $this->option('status', $row['status']),
                    'priority' => $this->option('priority', $row['priority']),
                ],
            ]);

            $this->backdate($task, 9 - $i % 9);
        }
    }

    private function notes(): void
    {
        foreach (ShowcaseData::NOTES as $row) {
            $note = resolve(CreateNote::class)->execute($this->as($row['by']), [
                'title' => $row['title'],
                ...$this->links($row),
                'custom_attributes' => ['body' => $row['body']],
            ]);

            $this->backdate($note, $row['age']);
        }
    }

    /**
     * @param  array{company: string, person?: string, opp?: string}  $row
     * @return array<string, list<string>>
     */
    private function links(array $row): array
    {
        return array_filter([
            'company_ids' => [(string) $this->records['company'][$row['company']]->getKey()],
            'people_ids' => isset($row['person']) ? [(string) $this->records['people'][$row['person']]->getKey()] : [],
            'opportunity_ids' => isset($row['opp']) ? [(string) $this->records['opportunity'][$row['opp']]->getKey()] : [],
        ]);
    }

    private function invitation(Workspace $workspace): void
    {
        WorkspaceInvitation::query()->where('workspace_id', $workspace->getKey())->delete();

        WorkspaceInvitation::factory()->create([
            'workspace_id' => $workspace->getKey(),
            'email' => ShowcaseData::INVITED,
            'role' => WorkspaceRole::Member->value,
            'created_at' => now()->subDay(),
            'expires_at' => now()->subDay()->addDays(WorkspaceInvitation::expiryDays()),
        ]);
    }

    private function backdate(Model $record, int $days): void
    {
        $created = now()->subDays(max(1, $days))->setTime(9 + crc32((string) $record->getKey()) % 8, crc32((string) $record->getKey()) % 60);

        DB::table($record->getTable())->where('id', $record->getKey())->update([
            'created_at' => $created,
            'updated_at' => $created->addDays(min(max(1, $days) - 1, crc32((string) $record->getKey()) % 5)),
        ]);

        DB::table('activity_log')->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())
            ->update(['created_at' => $created, 'updated_at' => $created]);
    }

    private function logos(): int
    {
        $missing = 0;

        foreach ($this->records['company'] as $company) {
            $fresh = Company::query()->whereKey($company->getKey())->firstOrFail();
            app()->call([new FetchFaviconForCompany($fresh), 'handle']);
            $missing += $fresh->refresh()->getFirstMediaUrl(Company::LOGO_MEDIA_COLLECTION) === '' ? 1 : 0;
        }

        return $missing;
    }
}
