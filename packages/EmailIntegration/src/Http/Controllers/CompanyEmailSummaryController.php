<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Exceptions\AiException;
use Relaticle\EmailIntegration\Models\AiSummary;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailThreadSummaryService;

final readonly class CompanyEmailSummaryController
{
    public function store(#[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, CompaniesTable $table, RecordEmailsQuery $emails, EmailThreadSummaryService $summaries): JsonResponse
    {
        Gate::authorize('viewAny', Email::class);
        $found = $emails->find($user, $table->company($company), $email);
        abort_unless($found instanceof Email, 404);
        Gate::authorize('viewBody', $found);
        $words = 'filament/pages/record-emails.actions.summarize_thread';

        try {
            $summary = $summaries->forEmail($found, $user);
        } catch (AiException|RequestException $exception) {
            report($exception);

            return response()->json(['text' => null, 'note' => __("{$words}.failed"), 'isFailed' => true]);
        }

        return response()->json([
            'text' => $summary?->summary,
            'note' => $summary instanceof AiSummary ? __("{$words}.generated", ['time' => $summary->created_at->diffForHumans()]) : __("{$words}.empty"),
            'isFailed' => false,
        ]);
    }
}
