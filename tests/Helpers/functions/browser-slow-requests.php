<?php

declare(strict_types=1);

function slowRequest(string $method, string $path, int $sendAfter = 0, int $answerAfter = 0): string
{
    return <<<JS
        (() => {
            const { open, send, abort } = XMLHttpRequest.prototype;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.isSlow = method.toUpperCase() === '{$method}' && new URL(url, location.href).pathname.endsWith('{$path}');
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.abort = function () {
                this.isAborted = true;
                abort.call(this);
                this.isSlow && this.onabort?.();
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (!this.isSlow) { return send.call(this, body); }
                const { onload } = this;
                this.onload = () => setTimeout(() => this.isAborted || onload.call(this), {$answerAfter});
                setTimeout(() => this.isAborted || send.call(this, body), {$sendAfter});
            };
        })()
        JS;
}

/** The parts an open page reads by itself answer after 2 seconds, and the pages at this address after 4. */
function slowParts(string $pages): string
{
    return <<<JS
        (() => {
            const { send, setRequestHeader } = XMLHttpRequest.prototype;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                this.isPart ||= name.toLowerCase() === 'x-inertia-partial-data';
                return setRequestHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.send = function (body) {
                const { onload } = this;
                this.onload = () => setTimeout(() => onload.call(this), this.isPart ? 2000 : this.responseURL.includes('{$pages}') ? 4000 : 0);
                return send.call(this, body);
            };
        })()
        JS;
}
