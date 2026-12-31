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
