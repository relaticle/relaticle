<?php

declare(strict_types=1);

namespace Database\Seeders\Personas;

use App\Actions\Company\CreateCompany;
use App\Actions\People\CreatePeople;
use App\Enums\CreationSource;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Actions\ActAsSystem;
use Relaticle\Sequences\Actions\EnrollRecord;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Actions\RunDueStep;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\SequencesQuery;

final class SequenceFixture implements WorkspaceFixture
{
    public function seed(Workspace $workspace): string
    {
        resolve(ActAsSystem::class)->execute($workspace, function () use ($workspace): void {
            $owner = $workspace->owner;
            Auth::setUser($owner);
            DB::transaction(function () use ($owner): void {
                $this->examples($owner);
            });
        });

        return 'Manual follow-ups in Sequences';
    }

    private function examples(User $owner): void
    {
        $demo = $this->publish($owner, 'Warehouse pilot after a demo', [
            $this->email('Send the barcode pilot checklist', 0, 'A one-aisle test for your warehouse',
                'You mentioned that the night shift still counts stock on paper. Could we try ten items in one aisle before changing the whole floor?',
                'Send me the scanner model and a sample export with item codes and bin numbers. I’ll set up the test with those columns.'),
            ['kind' => 'task', 'gap' => 2, 'title' => 'Call to confirm the pilot aisle and shift lead', 'notes' => 'Ask which aisle has the most count corrections. Agree on a shift lead and a 30-minute slot outside picking hours.'],
            $this->email('Offer a smaller scanner test', 3, 'Can we start with one shelf?',
                'I missed you by phone. If a full aisle is too much this week, one shelf and ten labels will tell us whether your scanners read the codes.',
                'Would you prefer a short video or a live test with your shift lead?'),
            ['kind' => 'task', 'gap' => 4, 'title' => 'Review pilot readiness with implementation', 'notes' => 'Check for a sample file and a named shift lead. Release the onboarding slot if neither has arrived.'],
        ]);
        if ($demo instanceof SequenceVersion) {
            $this->run($owner, $demo, 'Maya Brooks', 'Birch Hardware', 'Warehouse Manager', '+13125550131', 3, ['sent']);
            $this->run($owner, $demo, 'Leo Vargas', 'Summit Cycle Supply', 'Operations Director', '+14155550144', 6, ['sent', 'completed']);
        }

        $quote = $this->publish($owner, 'Second location quote review', [
            $this->email('Share the two-site price breakdown', 0, 'Adding your second stockroom',
                'The second location adds $240 a month for six scanners. The $450 setup fee covers label templates and one training session for both shifts.',
                'Would it help to split setup and monthly costs into separate purchase orders?'),
            ['kind' => 'task', 'gap' => 3, 'title' => 'Call about purchasing approval and the opening date', 'notes' => 'Confirm the budget owner, purchase order number and the last day to ship scanners before the new site opens.'],
            ['kind' => 'task', 'gap' => 2, 'title' => 'Review the scanner reservation', 'notes' => 'Check the signed quote before releasing hardware. If approval is still pending, ask dispatch to extend the hold.'],
        ]);
        if ($quote instanceof SequenceVersion) {
            $this->run($owner, $quote, 'Nia Foster', 'Canal Street Kitchens', 'Purchasing Manager', '+12125550116', 4, ['sent'], 'Nia asked us to wait until the landlord signs off on the second site. Check back after the inspection.');
        }

        $launch = $this->publish($owner, 'First stock count after launch', [
            ['kind' => 'task', 'title' => 'Compare the first count with the import', 'notes' => 'Check the ten highest-value items against the opening balance. Flag duplicate barcodes and missing bins before the next shift.'],
            $this->email('Ask the floor lead to verify exceptions', 1, 'How did the first stock count go?',
                'Your first count is in. Under Reports, open Count differences and sort by quantity. Can you check the top three rows against the shelf labels?',
                'If a bin looks wrong, reply with the bin number and I’ll trace it back to the import.'),
            ['kind' => 'task', 'gap' => 3, 'title' => 'Hand the account over to support', 'notes' => 'Verify that the second count synced. Share the scanner model, shift lead and any open label issues with support.'],
        ]);
        if ($launch instanceof SequenceVersion) {
            $this->run($owner, $launch, 'Owen Park', 'Harbor Fasteners', 'Inventory Lead', '+16175550128', 12, ['completed', 'sent', 'completed']);
            $this->run($owner, $launch, 'Sara Malik', 'Cedar Lighting', 'Floor Supervisor', '+12065550173', 8, ['completed', 'sent', 'completed']);
        }

        $name = 'Annual scanner fleet renewal';
        if (! Sequence::query()->where('name', $name)->exists()) {
            $this->draft($owner, $name, [
                ['kind' => 'task', 'title' => 'Audit scanner use before renewal', 'notes' => 'Compare leased devices with active serial numbers from the last 30 days. Separate spare units from lost devices.'],
                $this->email('Confirm the renewal quantity', 2, 'How many scanners should we renew?',
                    'Before I prepare the annual quote, could you check how many spare scanners you still need for busy weeks?',
                    'We can remove unused units before the next invoice. Are any shifts adding staff this quarter?'),
                ['kind' => 'task', 'gap' => 5, 'title' => 'Call to agree on returns and the renewal date', 'notes' => 'Read back the final quantity. Confirm the return address for spare units and who can sign the renewal.'],
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function email(string $title, int $gap, string $subject, string $opening, string $ask): array
    {
        return ['kind' => 'email', 'title' => $title, 'gap' => $gap, 'subject' => $subject,
            'body' => "<p>Hi {{recipient.first_name}},</p><p>$opening</p><p>$ask</p><p>Olivia</p>"];
    }

    /** @param list<array<string, mixed>> $steps */
    private function draft(User $owner, string $name, array $steps): Sequence
    {
        return resolve(SaveSequence::class)->execute($owner, null, [
            'name' => $name, 'timezone' => 'America/Chicago',
            'steps' => array_map(static fn (array $step): array => [...$step, 'id' => (string) Str::ulid(), 'unit' => 'business'], $steps),
        ], 0);
    }

    /** @param list<array<string, mixed>> $steps */
    private function publish(User $owner, string $name, array $steps): ?SequenceVersion
    {
        if (Sequence::query()->where('name', $name)->exists()) {
            return null;
        }

        return Date::withTestNow(today()->subWeekdays(15), function () use ($owner, $name, $steps): SequenceVersion {
            $sequence = $this->draft($owner, $name, $steps);
            $version = resolve(PublishSequence::class)->execute($owner, $sequence, 1);
            resolve(SetSequenceEnabled::class)->execute($owner, $sequence, 2, true);

            return $version;
        });
    }

    /** @param list<string> $outcomes */
    private function run(User $owner, SequenceVersion $version, string $name, string $business, string $role, string $phone, int $daysAgo, array $outcomes, ?string $pause = null): void
    {
        $start = today()->subWeekdays($daysAgo)->setTime(16, 0);
        $row = Date::withTestNow($start, function () use ($owner, $version, $name, $business, $role, $phone): Enrollment {
            $email = Str::slug($name, '.').'@'.Str::slug($business).'.test';
            $person = CurrentSource::during(CreationSource::SAMPLE, function () use ($owner, $name, $business, $role, $phone, $email): People {
                $company = resolve(CreateCompany::class)->execute($owner, ['name' => $business, 'account_owner_id' => $owner->id]);

                return resolve(CreatePeople::class)->execute($owner, ['name' => $name, 'company_id' => $company->id,
                    'custom_attributes' => ['emails' => [$email], 'job_title' => $role, 'phone_number' => $phone]]);
            });
            $preview = resolve(SequencesQuery::class)->preview($owner, [
                'sequence_id' => $version->sequence_id, 'source_type' => 'people', 'source_id' => $person->id, 'address' => $email,
            ]);
            $result = resolve(EnrollRecord::class)->execute($owner, $version, SequenceOperation::enrollment($preview['record']), (string) Str::ulid());

            return Enrollment::query()->findOrFail($result->enrollmentId);
        });

        foreach ($outcomes as $outcome) {
            $run = $row->run()->sole();
            Date::withTestNow($run->wake_at, function () use ($owner, $row, $run, $outcome): void {
                resolve(RunDueStep::class)->execute($row->workspace_id, $run->id, $run->step_id);
                resolve(ResolveStep::class)->execute($owner, $row, $run->step_id, new StepOutcome($outcome, now()), (string) Str::ulid());
            });
        }

        $run = $row->run()->sole();
        if ($pause) {
            resolve(PauseRun::class)->execute($owner, $row, $run->step_id, $pause, (string) Str::ulid());
        } elseif ($run->state === 'waiting') {
            resolve(RunDueStep::class)->execute($row->workspace_id, $run->id, $run->step_id);
        }
    }
}
