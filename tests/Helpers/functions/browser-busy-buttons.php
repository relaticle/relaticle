<?php

declare(strict_types=1);

const BUSY_BUTTONS = 'window.busyButtons';

function watchBusyButtons(mixed $page, string $selector): void
{
    $selector = json_encode($selector, JSON_THROW_ON_ERROR);

    $page->script(<<<JS
        (() => {
            window.busyButtons = [];
            document.querySelectorAll({$selector}).forEach((button, index) => {
                new MutationObserver(() => {
                    if (button.getAttribute('aria-disabled') && ! window.busyButtons.includes(index)) window.busyButtons.push(index);
                }).observe(button, { attributes: true, attributeFilter: ['aria-disabled'] });
            });
        })()
    JS);
}
