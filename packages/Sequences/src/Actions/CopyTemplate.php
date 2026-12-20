<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;
use Relaticle\EmailIntegration\Services\HtmlSanitizerService;
use Relaticle\Sequences\Queries\VariableValuesQuery;

final readonly class CopyTemplate
{
    private const array PATHS = ['name' => 'recipient.name', 'company' => 'company.name', 'today' => 'date.today'];

    private const string TAGS = '#<span\b[^>]*\bdata-type="mergeTag"[^>]*>.*?</span>|\{\{\s*([^{}]+?)\s*\}\}|\{([^{}]+)\}#is';

    public function __construct(
        private VariableValuesQuery $variables,
        private EmailTemplateRenderService $templates,
        private HtmlSanitizerService $sanitizer,
    ) {}

    /** @return array{subject: string, body: string} */
    public function execute(User $user, string $templateId): array
    {
        abort_unless(EmailIntegrationServiceProvider::enabled(), 404);
        $template = EmailTemplate::query()->where('workspace_id', $user->currentWorkspace->id)->findOrFail($templateId);
        abort_unless($user->can('view', $template), 403);

        $catalog = $this->variables->catalog($user->currentWorkspace);
        $convert = fn (string $text): string => (string) preg_replace_callback(self::TAGS, function (array $match) use ($catalog): string {
            $raw = $match[2] ?? $match[1] ?? (preg_match('/\bdata-id="([^"]+)"/', $match[0], $id) === 1 ? $id[1] : '');
            $key = $this->key(html_entity_decode($raw));
            $path = $key === null ? null : (self::PATHS[$key] ?? 'recipient.'.$key);

            return match (true) {
                $path !== null && isset($catalog[$path]) => '{{'.$path.'}}',
                $key === null && isset($match[2]) => $match[0],
                default => '['.(EmailTemplateRenderService::MERGE_TAGS[$key] ?? trim($raw)).']',
            };
        }, $text);

        return [
            'subject' => Str::limit(Str::squish($convert((string) $template->subject)), 255, ''),
            'body' => $this->sanitizer->sanitizeRichText($convert($this->templates->stripSignatureBlock((string) $template->body_html))),
        ];
    }

    private function key(string $raw): ?string
    {
        $name = Str::lower(Str::squish($raw));
        foreach (EmailTemplateRenderService::MERGE_TAGS as $key => $label) {
            if (in_array($name, [$key, Str::lower($label), str_replace(' ', '_', Str::lower($label))], true)) {
                return $key;
            }
        }

        return null;
    }
}
