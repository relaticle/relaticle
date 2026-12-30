<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Contracts\FieldWriter;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\Enrichment\AutofillRuns;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

/**
 * @phpstan-type Variable array{path: string, label: string, icon: string}
 */
final readonly class RecordAutofillSettingController
{
    private const string PATH = 'settings.additional.'.AutofillSetting::KEY.'.';

    public function __construct(
        private AutofillRuns $runs,
        private RecordFactsQuery $facts,
        private FieldWriter $writer,
    ) {}

    public function edit(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('attribute')] string $attribute, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $attribute = $this->attribute($workspace, $records, $attribute);

        return response()->json([
            'setting' => AutofillSetting::of($attribute)->stored(),
            'types' => array_map(static fn (AutofillType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'description' => $type->description(),
                'icon' => IconPath::for($type->icon()),
                'placeholder' => $type->placeholder(),
                'help' => $type->help(),
            ], AttributesAutofill::typesFor($attribute)),
            'variables' => array_map(fn (array $variable): array => [
                ...$this->drawn($variable),
                'children' => array_map($this->drawn(...), $variable['children'] ?? []),
            ], $this->facts->tree($attribute)),
            'limits' => ['prompt' => AutofillSetting::MAX_PROMPT, 'fallback' => AutofillSetting::MAX_FALLBACK],
        ]);
    }

    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('attribute')] string $attribute, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $attribute = $this->attribute($workspace, $records, $attribute);

        try {
            $this->writer->update($attribute, ['settings' => ['additional' => [
                AutofillSetting::KEY => ['enabled' => true, ...$request->only(['type', 'prompt', 'confidence', 'new_options', 'every_attribute'])],
            ]]]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(Arr::mapWithKeys($exception->errors(), static fn (array $messages, string $key): array => [
                Str::startsWith($key, self::PATH) ? Str::after($key, self::PATH) : 'type' => $messages,
            ]));
        }

        return response()->json(['status' => 'success', 'title' => __('filament-actions::edit.single.notifications.saved.title')]);
    }

    private function attribute(Workspace $workspace, RecordPage $records, string $id): CustomAttribute
    {
        abort_unless(CustomAttributesPlugin::get()->isAuthorized(), 403);

        return $this->runs->attributes($workspace, $records->entity()->value)->findOrFail($id);
    }

    /**
     * @param  Variable  $variable
     * @return Variable
     */
    private function drawn(array $variable): array
    {
        return ['path' => $variable['path'], 'label' => $variable['label'], 'icon' => IconPath::for($variable['icon'])];
    }
}
