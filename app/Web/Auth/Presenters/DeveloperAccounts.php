<?php

declare(strict_types=1);

namespace App\Web\Auth\Presenters;

use App\Enums\WorkspaceRole;
use Database\Seeders\Personas\Persona;
use Database\Seeders\Personas\PersonaCatalog;
use Illuminate\Support\Facades\Route;

/**
 * The seeded accounts a developer signs in to with one click. Only a local install lists them.
 */
final readonly class DeveloperAccounts
{
    /**
     * @return array{text: string, url: string, redirect: string, rows: list<array{email: string, title: string, label: string, tone: string, isTeammate: bool}>}|null
     */
    public function list(): ?array
    {
        if (! app()->isLocal() || ! Route::has('loginLinkLogin')) {
            return null;
        }

        $members = PersonaCatalog::seededMembers();
        $rows = array_values(PersonaCatalog::seeded()->flatMap(static fn (Persona $persona): array => [
            [
                'email' => $persona->email,
                'title' => $persona->purpose,
                'label' => $persona->expect?->getLabel() ?? __('No workspace'),
                'tone' => $persona->expect?->getColor() ?? 'gray',
                'isTeammate' => false,
            ],
            ...$members->only(array_column($persona->members, 'email'))->map(static fn (WorkspaceRole $role, string $email): array => [
                'email' => $email,
                'title' => $role->description(),
                'label' => $role->label(),
                'tone' => 'gray',
                'isTeammate' => true,
            ])->values()->all(),
        ])->all());

        return $rows === [] ? null : [
            'text' => __('Local test accounts. Password: :password', ['password' => PersonaCatalog::PASSWORD]),
            'url' => route('loginLinkLogin'),
            'redirect' => url()->getAppUrl(),
            'rows' => $rows,
        ];
    }
}
