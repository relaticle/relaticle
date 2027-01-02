<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Support\CustomAttributes\CanonicalValue;
use Illuminate\Support\Facades\Crypt;

/**
 * The value of one field as the member saw it: a built-in column or a custom attribute.
 */
final readonly class SeenValue
{
    // The form stores an untouched rich text as this.
    private const string EMPTY_RICH_TEXT = '<p></p>';

    // Keyed, because the browser holds it and a plain hash of a short value can be guessed.
    public function __construct(
        public string|CustomAttribute $field,
        public string $fingerprint,
    ) {}

    public static function of(Company|People|Opportunity $record, string|CustomAttribute $field): self
    {
        $record->loadMissing('customAttributeValues.customAttribute');
        $value = $field instanceof CustomAttribute
            ? ['custom_attributes', $field->code, self::canonical($field, $record->getCustomAttributeValue($field))]
            : ['column', $field, $record->getRawOriginal($field)];
        $secret = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.seen-value.v1');

        return new self($field, hash_hmac('sha256', json_encode([$record->getMorphClass(), $record->getKey(), ...$value], JSON_THROW_ON_ERROR), $secret));
    }

    public function isHeldBy(Company|People|Opportunity $record): bool
    {
        return hash_equals(self::of($record, $this->field)->fingerprint, $this->fingerprint);
    }

    /**
     * @return array<int, string>
     */
    private static function canonical(CustomAttribute $field, mixed $value): array
    {
        return array_values(array_diff(CanonicalValue::each($field, $value), [self::EMPTY_RICH_TEXT]));
    }
}
