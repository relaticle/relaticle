<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Facts;

use App\Mcp\Servers\RelaticleServer;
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
use App\Support\Media\TemporaryUploads;
use App\Support\Media\UploadAllowlist;
use Illuminate\Support\Number;
use Laravel\Mcp\Server\Tool;
use ReflectionClass;

final readonly class McpToolCatalog
{
    /** @var array<string, list<class-string<Tool>>> */
    public const array GROUPS = [
        'discovery' => [SearchTool::class, FetchTool::class],
        'account' => [WhoAmiTool::class],
        'workspace' => [
            GetCrmSchemaTool::class,
            GetCrmSummaryTool::class,
            AggregateOpportunitiesTool::class,
            ListActivityTool::class,
            ListCustomAttributesTool::class,
        ],
        'companies' => [ListCompaniesTool::class, GetCompanyTool::class, CreateCompanyTool::class, UpdateCompanyTool::class, DeleteCompanyTool::class],
        'people' => [ListPeopleTool::class, GetPeopleTool::class, CreatePeopleTool::class, UpdatePeopleTool::class, DeletePeopleTool::class],
        'opportunities' => [
            ListOpportunitiesTool::class,
            GetOpportunityTool::class,
            CreateOpportunityTool::class,
            UpdateOpportunityTool::class,
            DeleteOpportunityTool::class,
        ],
        'tasks' => [
            ListTasksTool::class,
            GetTaskTool::class,
            CreateTaskTool::class,
            UpdateTaskTool::class,
            DeleteTaskTool::class,
            AttachTaskToEntitiesTool::class,
            DetachTaskFromEntitiesTool::class,
        ],
        'notes' => [
            ListNotesTool::class,
            GetNoteTool::class,
            CreateNoteTool::class,
            UpdateNoteTool::class,
            DeleteNoteTool::class,
            AttachNoteToEntitiesTool::class,
            DetachNoteFromEntitiesTool::class,
        ],
        'sequences' => [
            Sequences\ListSequencesTool::class,
            Sequences\GetSequenceTool::class,
            Sequences\SaveSequenceTool::class,
            Sequences\PublishSequenceTool::class,
            Sequences\ManageSequencesTool::class,
            Sequences\PreviewEnrollmentTool::class,
            Sequences\EnrollRecordsTool::class,
            Sequences\ListSequenceRunsTool::class,
            Sequences\UpdateSequenceRunTool::class,
            Sequences\SequenceReportTool::class,
        ],
        'email' => [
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
        ],
        'files' => [UploadFileTool::class, CreateUploadUrlTool::class],
    ];

    public static function registeredCount(): int
    {
        return count(new ReflectionClass(RelaticleServer::class)->getProperty('tools')->getDefaultValue());
    }

    public static function table(string $group): string
    {
        $rows = array_map(function (string $tool): array {
            $name = resolve($tool)->name();

            return ["`{$name}`", __("docs-mcp-tools.tools.{$name}", self::replacements($tool))];
        }, self::GROUPS[$group]);

        return DocFacts::table([__('Tool'), __('Description')], $rows);
    }

    /**
     * @param  class-string<Tool>  $tool
     * @return array<string, string>
     */
    private static function replacements(string $tool): array
    {
        return match ($tool) {
            UploadFileTool::class => [
                'max_size' => DocFacts::fileSize(UploadAllowlist::maxBytes()),
                'calls' => (string) Number::format(UploadFileTool::UPLOADS_PER_HOUR),
            ],
            CreateUploadUrlTool::class => [
                'expiry' => (string) Number::format(CreateUploadUrlTool::EXPIRY_MINUTES),
                'claim' => (string) Number::format(TemporaryUploads::RETENTION_MINUTES),
                'calls' => (string) Number::format(CreateUploadUrlTool::URLS_PER_HOUR),
            ],
            default => [],
        };
    }
}
