<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Number;
use Relaticle\ImportWizard\Support\ImportFileLoader;

final class ImportFileRequest extends FormRequest
{
    /** The largest file that arrives: our own limit, or the one of the server when that is lower. */
    public static function maxBytes(): int
    {
        return (int) min(config()->integer('import-wizard.max_file_size'), UploadedFile::getMaxFilesize());
    }

    public static function tooLarge(): string
    {
        return __('import-wizard-new::validation.too_large', ['size' => Number::fileSize(self::maxBytes())]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(ImportFileLoader $loader): array
    {
        return [
            'file' => [
                'bail',
                'required',
                'file',
                static function (string $attribute, UploadedFile $file, Closure $fail) use ($loader): void {
                    if (! $loader->accepts($file->getClientOriginalExtension(), (string) file_get_contents($file->path(), length: ImportFileLoader::SAMPLE_BYTES))) {
                        $fail(__('import-wizard-new::validation.csv_only'));
                    }
                },
                'max:'.intdiv(self::maxBytes(), 1024),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $file = $this->file('file');
        $isCut = $file instanceof UploadedFile && $file->getError() === UPLOAD_ERR_INI_SIZE;

        return [
            'file.required' => __('import-wizard-new::validation.upload_failed'),
            'file.uploaded' => $isCut ? self::tooLarge() : __('import-wizard-new::validation.upload_failed'),
            'file.max' => self::tooLarge(),
        ];
    }

    public function csv(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
