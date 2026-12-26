<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Relaticle\CustomAttributes\Enums\WriteSource;

enum CreationSource: string implements HasColor, HasLabel
{
    /**
     * Created through the web application interface by a user.
     * This includes records created through forms, dashboards, and
     * admin interfaces where a user directly inputs the data.
     */
    case WEB = 'web';

    /**
     * Sample records seeded when the workspace was created.
     */
    case SAMPLE = 'sample';

    /**
     * Created through bulk data import functionality.
     * This applies to records generated when users upload files
     * (CSV, Excel, etc.) through import tools or when data is
     * migrated from another system in bulk operations.
     */
    case IMPORT = 'import';

    /**
     * Created through the REST API.
     * This applies to records created by external integrations
     * and third-party applications using API tokens.
     */
    case API = 'api';

    /**
     * Created through the MCP server by AI agents.
     * This applies to records created via Model Context Protocol
     * tools, typically by AI assistants interacting with the system.
     */
    case MCP = 'mcp';

    /**
     * Created through the dashboard AI chat assistant.
     */
    case CHAT = 'chat';

    case MAILBOX = 'mailbox';

    case SYSTEM = 'system';

    case ENRICHMENT = 'enrichment';

    case AI = 'ai';

    /**
     * Written by a sequence step that runs without a person.
     */
    case SEQUENCE = 'sequence';

    /** @return list<self> */
    public static function automated(): array
    {
        return [self::SAMPLE, self::MAILBOX, self::SYSTEM, self::SEQUENCE];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<self> */
    public static function recordSources(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $source): bool => ! $source->namesActor()));
    }

    /** @return array<string, string> */
    public static function recordOptions(): array
    {
        return array_column(array_map(static fn (self $source): array => [$source->value, $source->getLabel()], self::recordSources()), 1, 0);
    }

    public function namesActor(): bool
    {
        return $this === self::ENRICHMENT || $this === self::AI;
    }

    public function writeSource(): WriteSource
    {
        return match ($this) {
            self::ENRICHMENT => WriteSource::Enrichment,
            self::AI => WriteSource::Ai,
            self::IMPORT => WriteSource::Import,
            default => WriteSource::User,
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::WEB => 'info',
            self::SAMPLE => 'warning',
            self::IMPORT => 'success',
            self::API => 'purple',
            self::MCP => 'gray',
            self::CHAT => 'indigo',
            self::MAILBOX => 'gray',
            self::SYSTEM => 'gray',
            self::ENRICHMENT => 'primary',
            self::AI => 'primary',
            self::SEQUENCE => 'gray',
        };
    }

    // One categorical slot each, validated for colour-vision separation on light and dark surfaces.
    public function chartColor(): string
    {
        return match ($this) {
            self::WEB => '#2a78d6',
            self::SAMPLE => '#d95926',
            self::IMPORT => '#1baf7a',
            self::API => '#c98500',
            self::MCP => '#d55181',
            self::CHAT => '#008300',
            self::MAILBOX => '#6250d6',
            self::SYSTEM => '#e34948',
            self::ENRICHMENT => '#00838f',
            self::AI => '#a855c7',
            self::SEQUENCE => '#7a8699',
        };
    }

    public function arrivedFrom(): string
    {
        return $this === self::MCP ? 'your connected assistant' : $this->value;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::WEB => __('enums/creation-source.web'),
            self::SAMPLE => __('enums/creation-source.sample'),
            self::IMPORT => __('enums/creation-source.import'),
            self::API => __('enums/creation-source.api'),
            self::MCP => __('enums/creation-source.mcp'),
            self::CHAT => __('enums/creation-source.chat', ['assistant' => config('chat.assistant_name')]),
            self::MAILBOX => __('enums/creation-source.mailbox'),
            self::SYSTEM => __('enums/creation-source.system'),
            self::ENRICHMENT => __('enums/creation-source.enrichment'),
            self::AI => __('enums/creation-source.ai'),
            self::SEQUENCE => __('enums/creation-source.sequence'),
        };
    }
}
