<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Enums\CreationSource;
use App\Mcp\Prompts\CrmOverviewPrompt;
use App\Mcp\Resources\CompanySchemaResource;
use App\Mcp\Resources\CrmSummaryResource;
use App\Mcp\Resources\NoteSchemaResource;
use App\Mcp\Resources\OpportunitySchemaResource;
use App\Mcp\Resources\PeopleSchemaResource;
use App\Mcp\Resources\TaskSchemaResource;
use App\Mcp\Tools\AggregateOpportunitiesTool;
use App\Mcp\Tools\Company\CreateCompanyTool;
use App\Mcp\Tools\Company\DeleteCompanyTool;
use App\Mcp\Tools\Company\GetCompanyTool;
use App\Mcp\Tools\Company\ListCompaniesTool;
use App\Mcp\Tools\Company\UpdateCompanyTool;
use App\Mcp\Tools\CreateUploadUrlTool;
use App\Mcp\Tools\Email\CancelEmailTool;
use App\Mcp\Tools\Email\CreateEmailDraftTool;
use App\Mcp\Tools\Email\DeleteEmailDraftTool;
use App\Mcp\Tools\Email\GetEmailTool;
use App\Mcp\Tools\Email\ListEmailAccountsTool;
use App\Mcp\Tools\Email\ListEmailsTool;
use App\Mcp\Tools\Email\RescheduleEmailTool;
use App\Mcp\Tools\Email\RetryEmailTool;
use App\Mcp\Tools\Email\SendEmailDraftTool;
use App\Mcp\Tools\Email\SendEmailTool;
use App\Mcp\Tools\Email\UpdateEmailDraftTool;
use App\Mcp\Tools\Enrichment\ApplyEnrichmentTool;
use App\Mcp\Tools\Enrichment\DismissEnrichmentTool;
use App\Mcp\Tools\Enrichment\GetEnrichmentTool;
use App\Mcp\Tools\Enrichment\RequestEnrichmentTool;
use App\Mcp\Tools\Enrichment\RunEnrichmentTool;
use App\Mcp\Tools\FetchTool;
use App\Mcp\Tools\GetCrmSchemaTool;
use App\Mcp\Tools\GetCrmSummaryTool;
use App\Mcp\Tools\ListActivityTool;
use App\Mcp\Tools\ListCustomAttributesTool;
use App\Mcp\Tools\Note\AttachNoteToEntitiesTool;
use App\Mcp\Tools\Note\CreateNoteTool;
use App\Mcp\Tools\Note\DeleteNoteTool;
use App\Mcp\Tools\Note\DetachNoteFromEntitiesTool;
use App\Mcp\Tools\Note\GetNoteTool;
use App\Mcp\Tools\Note\ListNotesTool;
use App\Mcp\Tools\Note\UpdateNoteTool;
use App\Mcp\Tools\Opportunity\CreateOpportunityTool;
use App\Mcp\Tools\Opportunity\DeleteOpportunityTool;
use App\Mcp\Tools\Opportunity\GetOpportunityTool;
use App\Mcp\Tools\Opportunity\ListOpportunitiesTool;
use App\Mcp\Tools\Opportunity\UpdateOpportunityTool;
use App\Mcp\Tools\People\CreatePeopleTool;
use App\Mcp\Tools\People\DeletePeopleTool;
use App\Mcp\Tools\People\GetPeopleTool;
use App\Mcp\Tools\People\ListPeopleTool;
use App\Mcp\Tools\People\UpdatePeopleTool;
use App\Mcp\Tools\SearchTool;
use App\Mcp\Tools\Sequences;
use App\Mcp\Tools\Task\AttachTaskToEntitiesTool;
use App\Mcp\Tools\Task\CreateTaskTool;
use App\Mcp\Tools\Task\DeleteTaskTool;
use App\Mcp\Tools\Task\DetachTaskFromEntitiesTool;
use App\Mcp\Tools\Task\GetTaskTool;
use App\Mcp\Tools\Task\ListTasksTool;
use App\Mcp\Tools\Task\UpdateTaskTool;
use App\Mcp\Tools\UploadFileTool;
use App\Mcp\Tools\WhoAmiTool;
use App\Support\CurrentSource;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Icon;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Override;

#[Name('Relaticle CRM')]
#[Version('3.0.0')]
#[Instructions('Relaticle is an open-source CRM for small B2B teams. This connection works in one workspace, the one the user authorized. It holds companies (the businesses the team sells to), people (contacts at those companies), opportunities (deals, usually with a stage, an amount and a close date), and tasks and notes linked to any of them. The email tools read and send through the mailboxes the user connected. When the user names a record, call search first and act on the id it returns. Before setting a custom attribute, such as an opportunity stage, call get-crm-schema-tool for that entity: field codes and option labels differ per workspace. For counts and pipeline totals, call get-crm-summary-tool or aggregate-opportunities-tool instead of paging through lists. Creates, updates and deletes apply at once, within the user\'s role, and deleted records can be restored in Relaticle. Send email only when the user asked for it.')]
#[Icon('brand/logomark.svg', 'image/svg+xml', ['any'])]
#[Icon('web-app-manifest-512x512.png', 'image/png', ['512x512'])]
final class RelaticleServer extends Server
{
    /** @var array<int, class-string<Tool>|Tool> */
    protected array $tools = [
        WhoAmiTool::class,
        SearchTool::class,
        FetchTool::class,
        GetCrmSchemaTool::class,
        GetCrmSummaryTool::class,
        AggregateOpportunitiesTool::class,
        ListActivityTool::class,
        ListCustomAttributesTool::class,
        CreateUploadUrlTool::class,
        UploadFileTool::class,
        ListCompaniesTool::class,
        GetCompanyTool::class,
        CreateCompanyTool::class,
        UpdateCompanyTool::class,
        DeleteCompanyTool::class,
        ListPeopleTool::class,
        GetPeopleTool::class,
        CreatePeopleTool::class,
        UpdatePeopleTool::class,
        DeletePeopleTool::class,
        ListOpportunitiesTool::class,
        GetOpportunityTool::class,
        CreateOpportunityTool::class,
        UpdateOpportunityTool::class,
        DeleteOpportunityTool::class,
        Sequences\ListSequencesTool::class,
        Sequences\GetSequenceTool::class,
        Sequences\SaveSequenceTool::class,
        Sequences\PublishSequenceTool::class,
        Sequences\PreviewEnrollmentTool::class,
        Sequences\EnrollRecordsTool::class,
        Sequences\ListSequenceRunsTool::class,
        Sequences\UpdateSequenceRunTool::class,
        Sequences\SequenceReportTool::class,
        ListTasksTool::class,
        GetTaskTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        DeleteTaskTool::class,
        AttachTaskToEntitiesTool::class,
        DetachTaskFromEntitiesTool::class,
        ListNotesTool::class,
        GetNoteTool::class,
        CreateNoteTool::class,
        UpdateNoteTool::class,
        DeleteNoteTool::class,
        AttachNoteToEntitiesTool::class,
        DetachNoteFromEntitiesTool::class,
        ListEmailsTool::class,
        GetEmailTool::class,
        ListEmailAccountsTool::class,
        CreateEmailDraftTool::class,
        UpdateEmailDraftTool::class,
        DeleteEmailDraftTool::class,
        SendEmailTool::class,
        SendEmailDraftTool::class,
        CancelEmailTool::class,
        RescheduleEmailTool::class,
        RetryEmailTool::class,
    ];

    /** @var array<int, class-string<Server\Resource>> */
    protected array $resources = [
        CompanySchemaResource::class,
        PeopleSchemaResource::class,
        OpportunitySchemaResource::class,
        TaskSchemaResource::class,
        NoteSchemaResource::class,
        CrmSummaryResource::class,
    ];

    /** @var array<int, class-string<Prompt>> */
    protected array $prompts = [
        CrmOverviewPrompt::class,
    ];

    /** @var array<int, class-string<Tool>> */
    private const array ENRICHMENT_TOOLS = [
        RequestEnrichmentTool::class,
        RunEnrichmentTool::class,
        GetEnrichmentTool::class,
        ApplyEnrichmentTool::class,
        DismissEnrichmentTool::class,
    ];

    #[Override]
    protected function boot(): void
    {
        $this->tools = [...$this->tools, ...self::ENRICHMENT_TOOLS];
        $this->defaultPaginationLength = count($this->tools);
        $this->maxPaginationLength = $this->defaultPaginationLength;
    }

    #[Override]
    protected function runMethodHandle(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        // A tool that yields a streamed result would run after this scope closes; none does.
        return CurrentSource::during(CreationSource::MCP, fn (): iterable|JsonRpcResponse => parent::runMethodHandle($request, $context));
    }
}
