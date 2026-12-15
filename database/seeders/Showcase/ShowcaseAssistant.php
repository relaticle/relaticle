<?php

declare(strict_types=1);

namespace Database\Seeders\Showcase;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Support\StoredSteps;
use Relaticle\Chat\Tools\Task\CreateTaskTool;

// The proposal comes from the real CreateTaskTool, so the card renders what a model's tool call
// would produce. Only the model turn that called it is written by hand.
final readonly class ShowcaseAssistant
{
    /** @var array<string, string> */
    private const array CONNECTORS = [
        '01a0c0de-0000-7000-8000-00000000c1a0' => 'Claude',
        '01a0c0de-0000-7000-8000-00000000c9a7' => 'ChatGPT',
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: int}> */
    private const array HISTORY = [
        ['Pipeline review for this week', 'Which opportunities close in the next 30 days?', 'Four opportunities close in the next 30 days, worth $171,000 together. Shopify Plus Rollout is furthest along, in Negotiation/Review.', 3],
        ['Overdue tasks', 'What is overdue on my side?', 'One task is overdue: Follow up on Figma legal review, due yesterday. Hannah sent two redlines on the data processing terms.', 27],
        ['Follow up with Priya Nair', 'Summarize where we are with Datadog.', 'Datadog Observability Seats is at Proposal/Price Quote for $38,500. Priya needs the security questionnaire back by Friday.', 52],
    ];

    public function reset(Workspace $workspace): void
    {
        $conversations = DB::table('agent_conversations')->where('workspace_id', $workspace->getKey())->pluck('id');

        DB::table('pending_actions')->where('workspace_id', $workspace->getKey())->delete();
        DB::table('agent_conversation_messages')->whereIn('conversation_id', $conversations)->delete();
        DB::table('agent_conversations')->whereIn('id', $conversations)->delete();
        DB::table('oauth_access_tokens')->whereIn('client_id', array_keys(self::CONNECTORS))->delete();
        DB::table('oauth_clients')->whereIn('id', array_keys(self::CONNECTORS))->delete();
    }

    /**
     * @param  array<string, User>  $members
     * @param  array<string, array<string, Model>>  $records
     */
    public function seed(Workspace $workspace, array $members, array $records): void
    {
        $marcus = $members['marcus'];

        foreach (self::HISTORY as [$title, $question, $answer, $hoursAgo]) {
            $id = $this->conversation($workspace, $marcus, $title, $hoursAgo);
            $this->messages($id, $marcus, $question, $answer, now()->subHours($hoursAgo));
        }

        $this->proposal($workspace, $marcus, $records);
        $this->connectors($workspace, $marcus);
    }

    private function conversation(Workspace $workspace, User $user, string $title, int $hoursAgo): string
    {
        $id = (string) Str::uuid7(now()->subHours($hoursAgo));

        DB::table('agent_conversations')->insert([
            'id' => $id,
            'participant_id' => $user->getKey(),
            'participant_type' => $user->getMorphClass(),
            'workspace_id' => $workspace->getKey(),
            'title' => $title,
            'created_at' => now()->subHours($hoursAgo),
            'updated_at' => now()->subHours($hoursAgo),
        ]);

        return $id;
    }

    /**
     * @param  list<array<string, mixed>>  $toolCalls
     */
    private function messages(string $conversationId, User $user, string $question, string $answer, mixed $at, array $toolCalls = []): void
    {
        $row = fn (string $role, string $content, string $steps, mixed $time): array => [
            'id' => (string) Str::uuid7($time),
            'conversation_id' => $conversationId,
            'participant_id' => $user->getKey(),
            'participant_type' => $user->getMorphClass(),
            'agent' => CrmAssistant::class,
            'role' => $role,
            'content' => $content,
            'attachments' => '[]',
            'steps' => $steps,
            'usage' => '{}',
            'meta' => '{}',
            'document' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $content]]]]], JSON_THROW_ON_ERROR),
            'created_at' => $time,
            'updated_at' => $time,
        ];

        $steps = $toolCalls === []
            ? StoredSteps::text($answer)
            : json_encode([
                ['content' => '', 'tool_calls' => $toolCalls, 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []],
                ['content' => $answer, 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []],
            ], JSON_THROW_ON_ERROR);

        DB::table('agent_conversation_messages')->insert([
            $row('user', $question, '[]', $at),
            $row('assistant', $answer, $steps, $at->addSeconds(6)),
        ]);
    }

    /**
     * @param  array<string, array<string, Model>>  $records
     */
    private function proposal(Workspace $workspace, User $marcus, array $records): void
    {
        $conversationId = $this->conversation($workspace, $marcus, 'Figma proposal follow-up', 0);
        $turnId = strtoupper((string) Str::ulid());
        $arguments = ['records' => [[
            'title' => 'Send updated proposal to Figma',
            'company_ids' => [(string) $records['company']['figma']->getKey()],
            'opportunity_ids' => [(string) $records['opportunity']['figma']->getKey()],
            'assignee_ids' => [(string) $marcus->getKey()],
            'custom_attributes' => ['status' => 'To do', 'priority' => 'High', 'due_date' => today()->addDays(3)->toDateString()],
        ]]];

        Auth::setUser($marcus);
        $result = (new CreateTaskTool)->setConversationId($conversationId)->setTurnId($turnId)->handle(new Request($arguments));
        Auth::forgetUser();

        $callId = 'toolu_'.Str::random(24);

        $this->messages($conversationId, $marcus,
            'Remind me to send the updated proposal to Figma on Friday, high priority.',
            'Here is the task I will create. Approve it to add it to your board.',
            now()->subMinutes(2),
            [['id' => $callId, 'name' => 'CreateTaskTool', 'arguments' => $arguments, 'result' => $result, 'result_id' => $callId]],
        );
    }

    private function connectors(Workspace $workspace, User $marcus): void
    {
        foreach (self::CONNECTORS as $clientId => $name) {
            DB::table('oauth_clients')->insert([
                'id' => $clientId,
                'name' => $name,
                'redirect_uris' => json_encode([$name === 'Claude' ? 'https://claude.ai/api/mcp/auth_callback' : 'https://chatgpt.com/connector_platform_oauth_redirect']),
                'grant_types' => json_encode(['authorization_code', 'refresh_token']),
                'revoked' => false,
                'created_at' => now()->subDays($name === 'Claude' ? 18 : 6),
                'updated_at' => now()->subDays($name === 'Claude' ? 18 : 6),
            ]);

            DB::table('oauth_access_tokens')->insert([
                'id' => bin2hex(random_bytes(40)),
                'user_id' => $marcus->getKey(),
                'client_id' => $clientId,
                'workspace_id' => $workspace->getKey(),
                'scopes' => '[]',
                'revoked' => false,
                'created_at' => now()->subDays(1),
                'updated_at' => now()->subDays(1),
                'expires_at' => now()->addDays(30),
            ]);
        }
    }
}
