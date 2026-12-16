<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\SavedView;

use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\User;
use App\Queries\Views\VisibleSavedViewsQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Services\Tools\SavedViewRules;
use Relaticle\Chat\Support\RecordChipRenderer;
use Relaticle\Chat\Support\RecordReferenceResolver;

final readonly class ListSavedViewsTool implements Tool
{
    public function __construct(
        private VisibleSavedViewsQuery $views,
        private SavedViewRules $rules,
        private RecordReferenceResolver $references,
    ) {}

    public function description(): string
    {
        return 'List the current user\'s saved views: the named table and board views they keep on a record type, each with its filter rules. '
            .'Saved views are personal: each user sees only their own. With entity_type it also returns `fields`, every field a view of that type can filter on, '
            .'with the conditions each accepts and its option labels. Call it with entity_type before CreateSavedViewTool or UpdateSavedViewTool.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity_type' => $schema->string()
                ->enum(array_column(CrmEntity::cases(), 'value'))
                ->description('The record type: company, people, opportunity, task or note. Omit to list views on every type, without `fields`.'),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();
        $entity = CrmEntity::tryFrom(is_string($request['entity_type'] ?? null) ? $request['entity_type'] : '');
        $views = [];

        foreach ($entity instanceof CrmEntity ? [$entity] : CrmEntity::cases() as $case) {
            foreach ($this->views->get($user, $user->currentWorkspace, $case) as $view) {
                $views[] = $this->view($user, $view);
            }
        }

        return (string) json_encode([
            'saved_views' => $views,
            ...$entity instanceof CrmEntity ? ['fields' => $this->rules->fields($entity, $user)] : [],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    private function view(User $user, SavedView $view): array
    {
        $conditions = $view->state->filters['conditions'] ?? null;
        $rules = is_array($conditions) && is_array($conditions['rules'] ?? null) ? array_values(array_filter($conditions['rules'], is_array(...))) : [];

        return [
            'id' => $view->getKey(),
            'name' => $view->name,
            'entity_type' => $view->entity->value,
            'type' => $view->type->value,
            'filters' => $rules,
            'filters_read_as' => $this->rules->describe($view->entity, $user, $rules),
            'url' => $this->references->referenceUrl(RecordChipRenderer::savedViewType($view->type), (string) $view->getKey()),
        ];
    }
}
