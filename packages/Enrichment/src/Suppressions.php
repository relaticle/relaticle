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
        $workspaceId = $this->workspaceId();
        $clean = array_values(array_filter($values, is_string(...)));
        if ($workspaceId === null || $clean === []) {
            return;
        }

        DB::table('linkedin_suppressions')->insertOrIgnore(array_map(fn (string $value): array => [
            'workspace_id' => $workspaceId, 'digest' => $this->digest($value),
        ], $clean));
    }

    public function suppressed(?string ...$values): bool
    {
        $workspaceId = $this->workspaceId();
        $clean = array_values(array_filter($values, is_string(...)));
        if ($workspaceId === null || $clean === []) {
            return false;
        }

        return DB::table('linkedin_suppressions')->where('workspace_id', $workspaceId)
            ->whereIn('digest', $this->digests(...$clean))->exists();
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
