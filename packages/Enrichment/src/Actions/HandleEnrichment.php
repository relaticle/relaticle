<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\People;
use App\Models\User;
use DomainException;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;

final readonly class HandleEnrichment
{
    public function __construct(
        private RequestEnrichment $request,
        private RunLinkedInLookup $run,
        private SaveLinkedInProfile $save,
        private LinkedInPilot $pilot,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(User $user, EnrichmentOperation $operation, array $input): array
    {
        throw_unless(EnrichmentAccess::allowed($user), DomainException::class, 'forbidden');
        $rules = $operation->rules();
        if (array_diff_key($input, $rules)) {
            throw ValidationException::withMessages(['input' => 'Unexpected enrichment arguments.']);
        }

        $data = validator($input, $rules)->validate();
        if ($operation === EnrichmentOperation::Request) {
            $person = $this->person($user, $data['record_id']);
            $review = match (EnrichmentKind::from($data['kind'])) {
                EnrichmentKind::PeopleLinkedIn => $this->request->execute($user, $person),
            };
        } else {
            $review = LinkedInReview::find($user, $data['id']);
            throw_unless($review, DomainException::class, 'expired');
            $person = $this->person($user, $review->recordId);
            if ($operation === EnrichmentOperation::Run && $review->status === 'pending') {
                try {
                    $review = $this->run->execute($user, $person, $review->id);
                } catch (DomainException $error) {
                    $review = LinkedInReview::find($user, $review->id);
                    throw_if(! $review instanceof LinkedInReview || ! in_array($review->status, ['running', 'failed'], true), $error);
                }
            }

            if (in_array($operation, [EnrichmentOperation::Dismiss, EnrichmentOperation::Apply], true)) {
                $review = $this->finish($user, $person, $review->id, $data['suggestion_id'] ?? null);
            }
        }

        return $this->result($user, $person, $review);
    }

    private function person(User $user, string $id): People
    {
        $person = People::query()->find($id);
        throw_unless($person && $user->can('view', $person) && $user->can('update', $person), DomainException::class, 'expired');

        return $person;
    }

    private function finish(User $user, People $person, string $id, ?string $selection): LinkedInReview
    {
        $result = LinkedInReview::lock($person)->get(function () use ($user, $person, $id, $selection): LinkedInReview {
            $review = LinkedInReview::find($user, $id);
            throw_unless($review, DomainException::class, 'expired');
            if ($review->closed()) {
                throw_unless($review->status === ($selection ? 'applied' : 'dismissed') && $review->selection === $selection, DomainException::class, 'closed');

                return $review;
            }

            throw_if($review->status === 'running', DomainException::class, 'busy');
            if ($selection === null) {
                return $review->transition($user, 'dismissed');
            }

            $index = array_search($selection, array_column($review->suggestions, 'id'), true);
            throw_if($index === false, DomainException::class, 'invalid_suggestion');

            return $this->save->execute($user, $person, $review->id, $index);
        });
        throw_unless($result, DomainException::class, 'busy');

        return $result;
    }

    /** @return array<string, mixed> */
    private function result(User $user, People $person, LinkedInReview $review): array
    {
        $result = [
            'id' => $review->id, 'kind' => EnrichmentKind::PeopleLinkedIn->value,
            'record_id' => $review->recordId, 'status' => $review->status, 'expires_at' => $review->expiresAt->toIso8601ZuluString(),
        ];
        if ($review->closed() || $review->status === 'running') {
            return $review->error ? $result + ['error' => $review->error] : $result;
        }

        $inputs = $this->pilot->inputs($user, $this->person($user, $person->id));
        throw_unless($inputs instanceof LookupInputs && $inputs->fingerprint() === $review->fingerprint, DomainException::class, 'changed');
        if ($review->status === 'pending') {
            return $result + ['disclosure' => array_filter([
                'notice' => __('enrichment::enrichment.live', ['limit' => LinkedInPilot::allowance($person->workspace_id)]),
                'email' => $inputs->email, 'name' => $inputs->name, 'company' => $inputs->company,
                'recipients' => $inputs->name ? ['Descovo via Treg', 'HarvestAPI via Treg'] : ['Descovo via Treg'],
                'monthly_limit' => LinkedInPilot::allowance($person->workspace_id),
            ])];
        }

        throw_if($this->pilot->suppressed(...array_column($review->suggestions, 'url')), DomainException::class, 'restricted');

        return $result + ['suggestions' => array_map(static fn (LinkedInSuggestion $suggestion): array => array_filter([
            'id' => $suggestion->id, 'url' => $suggestion->url, 'name' => $suggestion->name, 'title' => $suggestion->title,
            'company' => $suggestion->company, 'evidence' => $suggestion->evidence,
        ], static fn (mixed $value): bool => $value !== null), $review->suggestions)];
    }
}
