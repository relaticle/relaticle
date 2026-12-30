<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Exceptions\AiException;
use Relaticle\EmailIntegration\Models\AiSummary;
use Relaticle\EmailIntegration\Queries\OpenedEmailQuery;
use Relaticle\EmailIntegration\Services\EmailThreadSummaryService;

final readonly class EmailSummaryController
{
    public function store(#[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, OpenedEmailQuery $emails, EmailThreadSummaryService $summaries): JsonResponse
    {
        $found = $emails->find($user, $workspace, $records?->entity(), $record, $email);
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
