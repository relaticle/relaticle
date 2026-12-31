<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\ComposerFiles;

/**
 * The email as the browser holds it. It is one JSON text, because new files can travel with it.
 */
final class ComposerRequest extends FormRequest
{
    /**
     * PHP drops the files above its own limit without a word, so the browser says how many it sent.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $files = $this->integer('fileCount');

        return [
            'draft' => ['required', 'json'],
            'fileCount' => ['integer', 'min:0'],
            'files' => $files > 0 ? ['required', 'list', "size:{$files}"] : ['prohibited'],
            'files.*' => ['file'],
        ];
    }

    public function draft(): ComposerDraft
    {
        $draft = ComposerDraft::validateAndCreate((array) json_decode($this->string('draft')->toString(), true));
        $draft->bodyHtml = resolve(ComposerContent::class)->fromEditor($draft->bodyHtml);

        return $draft;
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploads(ComposerDraft $draft): array
    {
        /** @var array<int, UploadedFile> $files */
        $files = $this->file('files', []);
        [$kept, $refused] = resolve(ComposerFiles::class)->accept($files, $draft->savedBytes());

        if ($refused !== []) {
            throw ValidationException::withMessages(['attachments' => (string) $refused[0]->body]);
        }

        return $kept;
    }
}
