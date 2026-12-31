<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Web\Attributes\Presenters\AutofillChoices;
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
use Relaticle\Enrichment\Kinds\AttributesAutofill;

final readonly class RecordAutofillSettingController
{
    private const string PATH = 'settings.additional.'.AutofillSetting::KEY.'.';

    public function __construct(
        private AutofillRuns $runs,
        private AutofillChoices $choices,
        private FieldWriter $writer,
    ) {}

    public function edit(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('attribute')] string $attribute, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $attribute = $this->attribute($workspace, $records, $attribute);

        return response()->json([
            'setting' => AutofillSetting::of($attribute)->stored(),
            ...$this->choices->of($attribute, AttributesAutofill::typesFor($attribute)),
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
}
