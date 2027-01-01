<?php

declare(strict_types=1);

use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
use Tests\Helpers\ChatBrowser;

/** @return list<string> */
function receiptLineTexts(AwaitableWebpage|Webpage $page): array
{
    return $page->script(<<<'JS'
        (() => Array.from(document.querySelectorAll('[data-proposal-line]')).map((line) => {
            const part = (selector) => line.querySelector(selector)?.textContent.replace(/\s+/g, ' ').trim() ?? '';

            return [part('[data-proposal-verb]'), part('[data-proposal-record-chip]') || part('[data-proposal-label]'), part('[data-proposal-meta]')]
                .filter(Boolean)
                .join(' | ');
        }))();
    JS);
}

/**
 * Draws finished replies under the open chat. One holds the Markdown of a reply that just arrived,
 * or with `prerendered` the HTML the server sends for the same reply after a reload.
 *
 * @param  list<array<string, mixed>>  $replies
 */
function drawReplies(AwaitableWebpage|Webpage $page, array $replies): void
{
    $resolveInterface = ChatBrowser::resolveInterface();
    $json = json_encode($replies, JSON_THROW_ON_ERROR);

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            for (const reply of {$json}) {
                data.messages.push(data.ensureClientKey({ role: 'assistant', rendered: true, prerendered: false, pending_actions: [], display_blocks: [], ...reply }));
            }
        })();
    JS);
}
