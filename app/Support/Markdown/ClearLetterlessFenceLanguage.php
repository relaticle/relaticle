<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\ExtensionInterface;

final readonly class ClearLetterlessFenceLanguage implements ExtensionInterface
{
    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addEventListener(DocumentParsedEvent::class, $this->clear(...));
    }

    // Phiki's CodeBlockRenderer throws a TypeError when the language word has no letter (```123).
    private function clear(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof FencedCode && preg_match('/[a-zA-Z]/', $node->getInfoWords()[0]) !== 1) {
                $node->setInfo((string) preg_replace('/^\S*/', '', (string) $node->getInfo()));
            }
        }
    }
}
