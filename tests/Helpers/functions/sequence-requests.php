<?php

declare(strict_types=1);

use Pest\Browser\Api\AwaitableWebpage;

function holdSequenceRequest(AwaitableWebpage $page, string $method): void
{
    $page->script(<<<JS
        (() => {
            const original = window.fetch;
            window.fetch = (input, init) => {
                if (!String(init?.body).includes('$method')) return original(input, init);
                window.fetch = original;
                return new Promise((resolve, reject) => {
                    window.resumeRequest = () => resolve(original(input, init));
                    window.failRequest = () => reject(new TypeError('Offline'));
                });
            };
        })();
        JS);
}
