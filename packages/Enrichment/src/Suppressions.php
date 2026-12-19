<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class Suppressions
{
    public function suppress(?string ...$values): void
    {
        DB::table('linkedin_suppressions')->insertOrIgnore(array_map(fn (string $value): array => [
            'workspace_id' => $this->workspaceId(), 'digest' => $this->digest($value),
        ], array_values(array_filter($values, is_string(...)))));
    }

    public function suppressed(?string ...$values): bool
    {
        return DB::table('linkedin_suppressions')->where('workspace_id', $this->workspaceId())
            ->whereIn('digest', $this->digests(...array_values(array_filter($values, is_string(...)))))->exists();
    }

    public function digest(string $value): string
    {
        return $this->keyed($value, Crypt::getKey());
    }

    /** @return list<string> */
    public function digests(string ...$values): array
    {
        $digests = [];
        // An opt-out recorded under a rotated application key still has to match.
        foreach (Crypt::getAllKeys() as $key) {
            foreach ($values as $value) {
                $digests[] = $this->keyed($value, $key);
            }
        }

        return $digests;
    }

    private function workspaceId(): ?string
    {
        return resolve(CurrentWorkspace::class)->get()?->getKey();
    }

    private function keyed(string $value, #[SensitiveParameter] string $appKey): string
    {
        return hash_hmac('sha256', $value, hash_hkdf('sha256', $appKey, 32, 'relaticle.linkedin.identity.v1'));
    }
}
