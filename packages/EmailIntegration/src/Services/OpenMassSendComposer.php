<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\Company;
use App\Models\People;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Relaticle\EmailIntegration\Support\PersonRecipientFormatter;

/**
 * @phpstan-type Draft array{massSend: true, recipients: list<array{personId: string, email: string, name: string}>, linkRecordType: class-string<Company>|null, linkRecordId: string|null}
 * @phpstan-type Notice array{status: 'warning', title: string, body: string}
 */
final readonly class OpenMassSendComposer
{
    public function __construct(
        private MassSendRecipientResolver $resolver,
    ) {}

    /**
     * @param  Collection<int, Model>  $records
     */
    public function execute(Component $page, Collection $records, bool $forCompanies): void
    {
        ['draft' => $draft, 'notice' => $notice] = $this->prepare($records, $forCompanies);

        if ($notice !== null) {
            Notification::make()->status($notice['status'])->title($notice['title'])->body($notice['body'])->send();
        }

        if ($draft !== null) {
            $page->dispatch('composer:open', payload: $draft);
        }
    }

    /**
     * @param  Collection<int, covariant Model>  $records
     * @return array{draft: Draft|null, notice: Notice|null}
     */
    public function prepare(Collection $records, bool $forCompanies): array
    {
        $result = $forCompanies
            ? $this->resolver->resolveFromCompanies($this->companyRecords($records))
            : $this->resolver->resolveFromPeople($this->peopleRecords($records));

        if ($result->recipients === []) {
            return ['draft' => null, 'notice' => [
                'status' => 'warning',
                'title' => __('filament/actions/mass-send.notifications.no_recipients.title'),
                'body' => __('filament/actions/mass-send.notifications.no_recipients.body'),
            ]];
        }

        $recipients = [];

        foreach ($result->recipients as $recipient) {
            $recipients[] = [
                'personId' => (string) $recipient['person']->getKey(),
                'email' => $recipient['email'],
                'name' => PersonRecipientFormatter::displayName($recipient['person'], $recipient['email']),
            ];
        }

        $company = $forCompanies && $records->count() === 1 ? $records->first() : null;

        return [
            'draft' => [
                'massSend' => true,
                'recipients' => $recipients,
                'linkRecordType' => $company instanceof Company ? Company::class : null,
                'linkRecordId' => $company instanceof Company ? (string) $company->getKey() : null,
            ],
            'notice' => $result->skipped === 0 ? null : [
                'status' => 'warning',
                'title' => __('filament/actions/mass-send.notifications.skipped.title'),
                'body' => trans_choice('filament/actions/mass-send.notifications.skipped.body', $result->skipped),
            ],
        ];
    }

    /**
     * @param  Collection<int, covariant Model>  $records
     * @return Collection<int, Company>
     */
    private function companyRecords(Collection $records): Collection
    {
        /** @var Collection<int, Company> $companies */
        $companies = $records
            ->filter(fn (Model $record): bool => $record instanceof Company)
            ->values();

        return $companies;
    }

    /**
     * @param  Collection<int, covariant Model>  $records
     * @return Collection<int, People>
     */
    private function peopleRecords(Collection $records): Collection
    {
        /** @var Collection<int, People> $people */
        $people = $records
            ->filter(fn (Model $record): bool => $record instanceof People)
            ->values();

        return $people;
    }
}
