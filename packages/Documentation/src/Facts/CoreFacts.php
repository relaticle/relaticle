<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Facts;

use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Support\Workspaces\RoleOptions;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Actions\StoreChatAttachment;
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
        $facts->define('roles.matrix', self::roleMatrix(...));

        foreach (WorkspaceCapability::cases() as $capability) {
            $facts->define("roles.can.{$capability->value}", fn (): string => self::rolesThatCan($capability));
        }

        $facts->define('deletion.grace_days', fn (): string => (string) Number::format(config()->integer('relaticle.deletion.grace_period_days')));
        $facts->define('chat.web_search_credits', fn (): string => (string) Number::format(config()->integer('chat.web_search_credit_cost')));
        $facts->define('chat.max_attachment_size', fn (): string => DocFacts::fileSize(StoreChatAttachment::MAX_KILOBYTES * 1024));

        self::registerMcp($facts);
    }

    private static function registerMcp(DocFacts $facts): void
    {
        $withoutEmail = fn (): int => McpToolCatalog::registeredCount() - count(McpToolCatalog::GROUPS['email']);
        $emailOn = fn (): bool => Feature::for(null)->active(EmailIntegration::class);

        $facts->define('mcp.tool_count', fn (): string => (string) Number::format(
            $emailOn() ? McpToolCatalog::registeredCount() : $withoutEmail(),
        ));
        $facts->define('mcp.tool_count_without_email', fn (): string => (string) Number::format($withoutEmail()));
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

    private static function rolesThatCan(WorkspaceCapability $capability): string
    {
        $holders = array_keys(array_filter(RoleOptions::matrix()[$capability->value] ?? []));

        return match ($holders) {
            [] => __('No role can do this.'),
            ['owner'] => __('Only the workspace owner can do this.'),
            default => __(':Roles can do this.', ['roles' => Arr::join(
                array_map(fn (string $role): string => __("workspaces.roles.{$role}.plural"), $holders),
                ', ',
                __(' and '),
            )]),
        };
    }
}
