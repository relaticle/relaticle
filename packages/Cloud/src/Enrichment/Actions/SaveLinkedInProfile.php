<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Actions;

use App\Actions\People\UpdatePeople;
use App\Enums\CrmEntity;
use App\Models\People;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;
use Relaticle\Cloud\Enrichment\LinkedInPilot;
use Relaticle\Cloud\Enrichment\LinkedInReview;

final readonly class SaveLinkedInProfile
{
    public function __construct(private LinkedInPilot $pilot, private UpdatePeople $update) {}

    public function execute(User $user, People $person, string $id, int $candidate): LinkedInReview
    {
        $saved = DB::transaction(function () use ($user, $person, $id, $candidate): LinkedInReview {
            $fresh = People::query()->whereKey($person->getKey())->lockForUpdate()->first();
            $review = LinkedInReview::get($user, $person, $id);
            $suggestion = $review?->suggestions[$candidate] ?? null;
            throw_if(! $review instanceof LinkedInReview || ! $suggestion, DomainException::class, 'expired');

            throw_unless($fresh, DomainException::class, 'changed');

            $fresh->setRelation('customAttributeValues', $fresh->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
            $inputs = $this->pilot->inputs($user, $fresh);
            throw_if(! $inputs instanceof LookupInputs || $inputs->fingerprint() !== $review->fingerprint || $this->pilot->suppressed($suggestion->url), DomainException::class, 'changed');

            $attributes = ['linkedin' => [$suggestion->url]];
            $rules = new ValidCustomAttributes($fresh->workspace_id, CrmEntity::People->value, $fresh->getKey());
            $data = ['custom_attributes' => $attributes];
            throw_if(validator($data, $rules->toRules($attributes))->fails(), DomainException::class, 'changed');

            try {
                $this->update->execute($user, $fresh, $data);
            } catch (UniqueConstraintViolationException) {
                throw new DomainException('changed');
            }

            return $review;
        });

        return $saved->transition($user, 'applied', selection: $saved->suggestions[$candidate]->id);
    }
}
