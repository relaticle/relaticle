<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\ConfigurableExtensionInterface;
use League\Config\ConfigurationBuilderInterface;
use Nette\Schema\Expect;

final readonly class DirectiveExtension implements ConfigurableExtensionInterface
{
    public function configureSchema(ConfigurationBuilderInterface $builder): void
    {
        $builder->addSchema('directives', Expect::structure([
            'version' => Expect::int()->default(1),
            'locale' => Expect::string()->nullable()->default(null),
        ]));
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment
            ->addBlockStartParser(new DirectiveStartParser, 80)
            ->addEventListener(DocumentParsedEvent::class, new AlertsToCallouts)
            ->addRenderer(Directive::class, new DirectiveRenderer);
    }
}
