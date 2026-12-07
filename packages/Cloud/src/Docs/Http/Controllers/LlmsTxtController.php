<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\Response;
use Relaticle\Cloud\Docs\Support\LlmsTxt;

final readonly class LlmsTxtController
{
    public function __construct(private LlmsTxt $llmsTxt) {}

    public function root(): Response
    {
        return $this->plainText($this->llmsTxt->root());
    }

    public function help(): Response
    {
        return $this->plainText($this->llmsTxt->help());
    }

    public function developers(): Response
    {
        return $this->plainText($this->llmsTxt->developers());
    }

    private function plainText(string $body): Response
    {
        return response($body, Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
