import Echo, { type EchoOptions } from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
    interface Window {
        echoSettings?: EchoOptions<'reverb'> | null;
        Echo?: Echo<'reverb'>;
    }
}

// The chat scripts read the connection from the window, as they do on the Livewire pages.
if (window.echoSettings) {
    window.Echo = new Echo({ ...window.echoSettings, Pusher });
}
