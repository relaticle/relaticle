<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;

final readonly class WithoutWebLink implements ValidationRule
{
    // Guards names that invitation emails carry to strangers in their subject.
    // A bare domain passes, because companies name their workspace after one.
    public const string PATTERN = '~://|\bwww\.|[\pL\pN-]\.\pL{2,}/\S~iu';

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && Str::isMatch(self::PATTERN, $value)) {
            $fail('validation.without_web_link')->translate();
        }
    }
}
