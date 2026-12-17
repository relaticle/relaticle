<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Facts;

use App\Concerns\ResolvesUpsertMatch;
use App\Data\ListQuery;
use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Features\Billing;
use App\Features\EmailIntegration;
use App\Models\Note;
use App\Models\WorkspaceInvitation;
use App\Rules\OwnedLinkTargets;
use App\Services\Notifications\DigestService;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\Media\UploadAllowlist;
use App\Support\Workspaces\InvitationCeiling;
use App\Support\Workspaces\RoleOptions;
use Carbon\CarbonInterval;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Laravel\Passport\Passport;
use Laravel\Pennant\Feature;
use ReflectionClassConstant;
use Relaticle\Chat\Actions\StoreChatAttachment;
use Relaticle\Chat\Enums\WebAccess;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Services\MyTasksService;
use Relaticle\Chat\Support\AttachedRows;
use Relaticle\Chat\Support\ModelDescriptor;
use Relaticle\EmailIntegration\Actions\PrepareAgentEmail;
use Relaticle\EmailIntegration\Actions\ReserveAgentHold;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\EmailForAgent;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\ImportWizard\Enums\ImportEntityType;

final readonly class CoreFacts
{
    public static function register(DocFacts $facts): void
    {
        $facts->define('import.max_rows', fn (): string => (string) Number::format(config()->integer('import-wizard.max_rows')));
        $facts->define('import.max_file_size', fn (): string => DocFacts::fileSize(config()->integer('import-wizard.max_file_size')));
        $facts->define('import.record_types', fn (): string => Arr::join(
            array_map(self::recordTypeLabel(...), ImportEntityType::cases()),
            ', ',
            __(' and '),
        ));
        $facts->define('api.limits', self::apiLimits(...));
        $facts->define('api.extra_resources', self::enrichmentResource(...));
        $facts->define('mcp.extra_tools', self::enrichmentTools(...));

        foreach (['workspace', 'read', 'write'] as $counter) {
            $facts->define("api.{$counter}_limit", fn (): string => (string) Number::format(Plan::default()->apiLimits()[$counter]));
        }

        $facts->define('api.page_size', fn (): string => (string) Number::format(ListQuery::DEFAULT_PER_PAGE));
        $facts->define('api.max_page_size', fn (): string => (string) Number::format(ListQuery::REST_MAX_PER_PAGE));
        $facts->define('api.max_page', fn (): string => (string) Number::format(ListQuery::MAX_PAGE));
        $facts->define('api.query_body_limit', fn (): string => DocFacts::fileSize(ListQuery::REST_MAX_BODY_KILOBYTES * 1024));
        // PHP forbids reading ResolvesUpsertMatch's constants directly, and every class using it lives in App\Http.
        $facts->define('api.upsert_match_limit', fn (): string => (string) Number::format((int) new ReflectionClassConstant(ResolvesUpsertMatch::class, 'REPORTED_MATCH_LIMIT')->getValue()));
        $facts->define('links.max_ids', fn (): string => (string) Number::format(OwnedLinkTargets::MAX_IDS));

        $facts->define('roles.matrix', self::roleMatrix(...));

        foreach (array_keys(RoleOptions::matrix()) as $capability) {
            $facts->define("roles.can.{$capability}", fn (): string => self::rolesThatCan($capability));
        }

        $facts->define('deletion.grace_days', fn (): string => (string) Number::format(config()->integer('relaticle.deletion.grace_period_days')));
        $facts->define('members.max_invites', fn (): string => (string) Number::format(WorkspaceInvitation::MAX_INVITES_PER_SUBMISSION));
        $facts->define('members.invites_per_window', fn (): string => (string) Number::format(WorkspaceInvitation::MAX_INVITES_PER_WINDOW));
        $facts->define('members.invite_window_seconds', fn (): string => (string) Number::format(WorkspaceInvitation::INVITE_WINDOW_SECONDS));
        $facts->define('members.invitation_expiry_days', fn (): string => (string) Number::format(WorkspaceInvitation::expiryDays()));
        $facts->define('members.workspace_invites_per_hour', fn (): string => (string) Number::format(InvitationCeiling::WORKSPACE_PER_HOUR));
        $facts->define('members.workspace_invites_per_day', fn (): string => (string) Number::format(InvitationCeiling::WORKSPACE_PER_DAY));
        $facts->define('members.sender_invites_per_hour', fn (): string => (string) Number::format(InvitationCeiling::INVITER_PER_HOUR));
        $facts->define('workspaces.max_owned', fn (): string => (string) Number::format(config()->integer('relaticle.workspaces.max_owned_per_user')));
        $facts->define('attributes.max_name_length', fn (): string => (string) Number::format(CustomAttributeDefinitionValidator::NAME_MAX_LENGTH));
        $facts->define('attributes.max_per_record_type', fn (): string => (string) Number::format(CustomAttributeDefinitionValidator::maxFields()));
        $facts->define('attributes.max_options', fn (): string => (string) Number::format(CustomAttributeDefinitionValidator::maxOptions()));
        $facts->define('records.max_domains', fn (): string => (string) Number::format(CompanyField::DOMAINS->getMaxValues()));
        $facts->define('records.max_emails', fn (): string => (string) Number::format(PeopleField::EMAILS->getMaxValues()));
        $facts->define('activity.retention_days', fn (): string => (string) Number::format(config()->integer('activitylog.clean_after_days')));
        $facts->define('editor.max_image_size', fn (): string => DocFacts::fileSize(UploadAllowlist::maxBytes()));
        $facts->define('notes.max_title_length', fn (): string => (string) Number::format(Note::TITLE_MAX_LENGTH));
        $facts->define('tasks.home_max_items', fn (): string => (string) Number::format(MyTasksService::MAX_ITEMS));
        $facts->define('tasks.digest_hour', fn (): string => sprintf('%02d:00', DigestService::SEND_HOUR));
        $facts->define('tasks.digest_active_days', fn (): string => (string) Number::format(DigestService::ACTIVE_WITHIN_DAYS));

        self::registerChat($facts);
        self::registerMcp($facts);
        self::registerEmail($facts);
    }

    private static function registerEmail(DocFacts $facts): void
    {
        $facts->define('email.default_hourly_limit', fn (): string => (string) Number::format(config()->integer('email-integration.outbox.defaults.hourly_send_limit')));
        $facts->define('email.default_daily_limit', fn (): string => (string) Number::format(config()->integer('email-integration.outbox.defaults.daily_send_limit')));
        $facts->define('email.max_queued', fn (): string => (string) Number::format(config()->integer('email-integration.outbox.max_queued_per_user')));
        $facts->define('email.undo_seconds', fn (): string => (string) Number::format(config()->integer('email-integration.outbox.undo_send_window_seconds')));
        $facts->define('email.assistant_hold_minutes', fn (): string => (string) Number::format(config()->integer('email-integration.outbox.agent_send_hold_seconds') / 60, maxPrecision: 1));
        $facts->define('email.assistant_body_limit', fn (): string => (string) Number::format(EmailForAgent::BODY_LIMIT));
        $facts->define('email.assistant_max_body', fn (): string => (string) Number::format(PrepareAgentEmail::MAX_BODY_LENGTH));
        $facts->define('email.max_attachment_size', fn (): string => DocFacts::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES));
        $facts->define('email.max_attachments_total', fn (): string => DocFacts::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES));
        $facts->define('email.microsoft_max_attachment_size', fn (): string => DocFacts::fileSize(ForwardAttachmentCopyService::GRAPH_MAX_INLINE_FILE_BYTES));
        $facts->define('email.subject_max_length', fn (): string => (string) Number::format(Email::SUBJECT_MAX_LENGTH));
        $facts->define('email.signature_name_max_length', fn (): string => (string) Number::format(EmailSignature::NAME_MAX_LENGTH));
        $facts->define('email.template_name_max_length', fn (): string => (string) Number::format(EmailTemplate::NAME_MAX_LENGTH));
        $facts->define('email.access_request_days', fn (): string => (string) Number::format(EmailAccessRequest::EXPIRES_AFTER_DAYS));
        $facts->define('mcp.email_due_window_hours', fn (): string => (string) Number::format(ReserveAgentHold::WINDOW_HOURS));
    }

    private static function registerChat(DocFacts $facts): void
    {
        $facts->define('chat.web_search_credits', fn (): string => (string) Number::format(config()->integer('chat.web_search_credit_cost')));
        $facts->define('chat.max_attachment_size', fn (): string => DocFacts::fileSize(StoreChatAttachment::MAX_KILOBYTES * 1024));
        $facts->define('chat.max_web_searches', fn (): string => (string) Number::format(WebAccess::MAX_SEARCHES));
        $facts->define('chat.attachment_rows', fn (): string => (string) Number::format(AttachedRows::INLINE_ROW_LIMIT));
        $facts->define('chat.max_batch_size', fn (): string => (string) Number::format(config()->integer('chat.max_batch_size')));
        $facts->define('chat.max_plan_steps', fn (): string => (string) Number::format(config()->integer('chat.max_plan_steps')));
        $facts->define('chat.reply_timeout', fn (): string => (string) Number::format(ProcessChatMessage::TIMEOUT_SECONDS));
        $facts->define('chat.proposal_expiry_hours', fn (): string => (string) Number::format(config()->integer('chat.pending_action_expiry_minutes') / 60, maxPrecision: 1));
        $facts->define('chat.setup_proposal_expiry_days', fn (): string => (string) Number::format(config()->integer('chat.setup_pending_action_expiry_minutes') / 1440, maxPrecision: 1));
        $facts->define('chat.text_file_limit', fn (): string => DocFacts::fileSize(AttachedRows::INLINE_BYTE_LIMIT));
        $facts->define('chat.conversation_text_limit', fn (): string => DocFacts::fileSize(config()->integer('chat.max_attached_text_bytes')));
        $facts->define('chat.models', self::chatModels(...));
    }

    private static function chatModels(): string
    {
        $plans = Feature::for(null)->active(Billing::class);

        return DocFacts::table(
            [__('Model'), __('Credit multiplier'), ...($plans ? [__('Lowest plan')] : [])],
            array_map(fn (ModelDescriptor $model): array => [
                $model->displayLabel(),
                Number::format($model->creditMultiplier, maxPrecision: 1).'x',
                ...($plans ? [$model->minPlan->marketingLabel()] : []),
            ], resolve(ModelRegistry::class)->offered()),
        );
    }

    private static function registerMcp(DocFacts $facts): void
    {
        $withoutEmail = fn (): int => McpToolCatalog::registeredCount() - count(McpToolCatalog::GROUPS['email']);
        $emailOn = fn (): bool => Feature::for(null)->active(EmailIntegration::class);

        $facts->define('mcp.url', fn (): string => url()->getMcpUrl());
        $facts->define('mcp.chatgpt_install', fn (): string => filled(config('chat.chatgpt_plugin_url'))
            ? __('Open the [Relaticle plugin](:url) and click **Install plugin**. It is also under **Settings > Plugins** in ChatGPT.', ['url' => config('chat.chatgpt_plugin_url')])
            : __('This install has no ChatGPT plugin, so add it as a custom MCP server. In ChatGPT on the web, open **Plugins**, select **+**, then **Add custom MCP server**. Enter `Relaticle` as the name and `:url` under **Connection**, set authentication to OAuth, select **I understand and want to continue**, then **Create as a plugin**. ChatGPT must reach this install over public HTTPS. Changing records needs a Business, Enterprise or Edu workspace that lets you add MCP servers, and on Pro the connection can only read.', ['url' => url()->getMcpUrl()]));
        $facts->define('mcp.limits', fn (): string => (string) Number::format(Plan::default()->mcpLimit()));
        $facts->define('mcp.refresh_token_days', fn (): string => (string) Number::format(CarbonInterval::instance(Passport::refreshTokensExpireIn())->totalDays));
        $facts->define('mcp.tool_count', fn (): string => (string) Number::format(
            $emailOn() ? McpToolCatalog::registeredCount() : $withoutEmail(),
        ));
        $facts->define('mcp.tool_count_without_email', fn (): string => (string) Number::format($withoutEmail()));
        $facts->define('mcp.email_max_recipients', fn (): string => (string) Number::format(PrepareAgentEmail::MAX_RECIPIENTS));
        $facts->define('mcp.email_max_due', fn (): string => (string) Number::format(config()->integer('email-integration.outbox.agent_max_held_per_user')));
        $facts->define('mcp.email', fn (): string => $emailOn()
            ? __('Agents can read and draft email through the MCP server on a connection that was given email access. Sending also needs the connection\'s send permission and a role that may send through an assistant.')
            : __('This install has no email tools.'));

        foreach (array_keys(McpToolCatalog::GROUPS) as $group) {
            $facts->define("mcp.tools.{$group}", fn (): string => McpToolCatalog::table($group));
        }
    }

    // The list sits mid-sentence, and only German capitalizes common nouns.
    private static function recordTypeLabel(ImportEntityType $type): string
    {
        return app()->getLocale() === 'de' ? $type->label() : mb_strtolower($type->label());
    }

    private static function enrichmentResource(): string
    {
        return Route::has('enrichments.store')
            ? '| Enrichment (private pilot) | `/v1/enrichments` requires `read`, `update` and `enrichment:use` on a workspace token. Each call takes a list of up to 50. |'
            : '';
    }

    private static function enrichmentTools(): string
    {
        if (! EnrichmentGate::configured()) {
            return '';
        }

        return <<<'MD'
            ### Private enrichment pilot

            These additional tools require an editor connection with `enrichment:use`. Only grant this permission to clients you trust to ask before spending and saving.

            1. Call `request-enrichment-tool` with `kind: people.linkedin` and up to 50 people in `record_ids`. Each item carries an enrichment `id` or an `error` code. Show the notice, inputs, recipients, cost ceiling and monthly limit.
            2. Ask whether the user has these details outside synced email and calendars and wants to spend one lookup per person. If confirmed, pass the `ids` to `run-enrichment-tool`. It queues the lookups and returns at once.
            3. Read a result with `get-enrichment-tool` and one `id`, or call `list-enrichments-tool` with `status: review`. Neither repeats a lookup.
            4. Show each candidate and its evidence. Only after a selection, pass `items` with `id` and `candidate_id` to `apply-enrichment-tool` to save the URL.
            5. If the user declines either step, call `dismiss-enrichment-tool` with `ids`. The people stay unchanged.
            MD;
    }

    private static function apiLimits(): string
    {
        $limits = Plan::default()->apiLimits();

        return DocFacts::table([__('Limit'), __('Per minute')], [
            [__('Requests per workspace'), (string) Number::format($limits['workspace'])],
            [__('Reads per token'), (string) Number::format($limits['read'])],
            [__('Writes per token'), (string) Number::format($limits['write'])],
        ]);
    }

    private static function roleMatrix(): string
    {
        $matrix = RoleOptions::matrix();
        $roleKeys = array_keys(array_first($matrix) ?? []);

        $rows = array_map(fn (string $capability): array => [
            WorkspaceCapability::from($capability)->label(),
            ...array_map(fn (string $role): string => $matrix[$capability][$role] ? __('Yes') : __('No'), $roleKeys),
        ], array_keys($matrix));

        return DocFacts::table(
            ['', ...array_map(fn (string $role): string => __("workspaces.roles.{$role}.label"), $roleKeys)],
            $rows,
        );
    }

    private static function rolesThatCan(string $capability): string
    {
        $holders = array_keys(array_filter(RoleOptions::matrix()[$capability] ?? []));

        return match ($holders) {
            ['owner'] => __('Only the workspace owner can do this.'),
            default => __(':Roles can do this.', ['roles' => Arr::join(
                array_map(fn (string $role): string => __("workspaces.roles.{$role}.plural"), $holders),
                ', ',
                __(' and '),
            )]),
        };
    }
}
