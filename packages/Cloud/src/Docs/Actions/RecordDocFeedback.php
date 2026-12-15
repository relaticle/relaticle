<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Actions;

use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Symfony\Component\HttpFoundation\Response;

final readonly class RecordDocFeedback
{
    public function __construct(private DocsRepository $repository) {}

    public function execute(string $path, string $locale, bool $helpful, ?string $comment): DocFeedback
    {
        abort_unless(
            $this->repository->find($path, $locale) instanceof DocPage
                || $this->repository->findCategory($path, $locale) instanceof DocCategory,
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );

        return DocFeedback::query()->create([
            'path' => $path,
            'locale' => $locale,
            'helpful' => $helpful,
            'comment' => $helpful ? null : $comment,
        ]);
    }
}
