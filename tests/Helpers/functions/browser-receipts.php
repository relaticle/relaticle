<?php

declare(strict_types=1);

use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;

/**
 * Each proposal receipt line in the transcript as "verb | record | meta", the parts a reader scans.
 *
 * @return list<string>
 */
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
