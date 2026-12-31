// Push-to-talk dictation for the composer. Registered as an Alpine component
// (see chat.js) and mounted as its own island inside the composer bar, so the
// full-page chat, the side panel and the dashboard all get it from the one
// shared partial without any of their Alpine roots knowing about it.
//
// It only ever puts text in the editor. Nothing here sends a message: the user
// reviews what came back and presses send like any other message.

import { pageRequest } from '@/lib/page-request';

// Ordered by preference. Chrome/Edge/Firefox take the first, Safari the last.
// Every entry must be covered by the server's mimetypes allowlist. A type the
// browser can record but the endpoint rejects would be a silent 422, so a
// browser supporting none of these is refused up front instead.
const RECORDING_TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'];

const MAX_RECORDING_MS = 120_000;

// Our own product choice, not a provider rule: a tap this short is an accidental
// press of the mic, so it is not worth an upload.
const MIN_RECORDING_MS = 500;

// Set explicitly rather than inherited: Chrome defaults this codec to 128 kbps
// (measured), which puts a full-length recording within a few percent of the
// server cap, and the default is free to change between engines and releases.
// Opus is a speech codec and 32 kbps is transparent for dictation, so pinning
// it makes the client ceiling a known number the server cap can be checked
// against. See the cap comment in TranscribeController.
const AUDIO_BITS_PER_SECOND = 32_000;

export function voiceRecorder({ findEditor = null, transcribeUrl, unsupportedText, deniedText, failedText, silentText }) {
    return {
        recording: false,
        transcribing: false,
        voiceError: null,
        // Elapsed seconds while recording, for the mm:ss readout next to the
        // mic: without it the 2-minute auto-stop arrives unannounced.
        recordingSeconds: 0,
        _elapsedTimer: null,

        recordingElapsed() {
            const m = Math.floor(this.recordingSeconds / 60);
            const s = String(this.recordingSeconds % 60).padStart(2, '0');
            return `${m}:${s}`;
        },

        // Kept off the reactive surface deliberately: a MediaRecorder wrapped
        // in Alpine's proxy loses its native `this` on the event callbacks.
        _recorder: null,
        _stopTimer: null,
        _root: null,
        _destroyed: false,

        init() {
            this._destroyed = false;
            this._root = this.$el;

            this.$watch(() => this.recording || this.transcribing, (busy) => {
                const editor = this.editorScope();
                if (editor) editor.dictating = busy;
            });
        },

        // wire:navigate tears this component down without firing onstop, so a
        // navigation mid-recording would leave the tab's recording indicator
        // lit and the mic hot. The tracks are released directly rather than via
        // stop(): stop() runs the full onstop handler, which would upload and
        // transcribe a recording nobody is waiting for, burning a rate-limit
        // slot on a component that no longer exists. The flag makes that
        // handler a no-op if the browser fires it anyway.
        destroy() {
            this._destroyed = true;
            clearTimeout(this._stopTimer);
            clearInterval(this._elapsedTimer);
            this._recorder?.stream?.getTracks().forEach((track) => track.stop());
            this._recorder = null;
        },

        // The composer bar is shared, so the editor is found by walking up from
        // this island rather than by a context name. This lands on the same
        // wrapper chatInterface.localEditor() and the dashboard's own helper
        // resolve, scoped to this instance by DOM ancestry instead of a selector.
        editorScope() {
            if (findEditor) return findEditor();
            const wrapper = this._root?.closest('[x-data*="chatEditor"]');
            return wrapper && window.Alpine ? window.Alpine.$data(wrapper) : null;
        },

        async toggleRecording() {
            if (this.recording) {
                this._recorder?.stop();
                return;
            }

            if (this.transcribing) return;

            this.voiceError = null;

            const mimeType = RECORDING_TYPES.find(
                (type) => window.MediaRecorder?.isTypeSupported?.(type),
            );

            if (! mimeType || ! navigator.mediaDevices?.getUserMedia) {
                this.voiceError = unsupportedText;
                return;
            }

            let stream;
            try {
                stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            } catch {
                this.voiceError = deniedText;
                return;
            }

            // The page was left while the browser asked for the microphone.
            if (this._destroyed) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            const chunks = [];
            let startedAt = Date.now();
            let recorder;
            try {
                // isTypeSupported above validates the mimeType but not its pairing with
                // the bitrate, so this can still throw. Nothing references the live
                // stream at that point (onstop is not wired and this._recorder is null),
                // which would leave the mic open and the recording indicator lit until
                // the page closed.
                recorder = new MediaRecorder(stream, { mimeType, audioBitsPerSecond: AUDIO_BITS_PER_SECOND });
            } catch {
                stream.getTracks().forEach((track) => track.stop());
                this.voiceError = failedText;
                return;
            }

            recorder.ondataavailable = (event) => {
                if (event.data.size > 0) chunks.push(event.data);
            };

            recorder.onstop = () => {
                clearTimeout(this._stopTimer);
                clearInterval(this._elapsedTimer);
                // Without this the browser keeps the tab's recording indicator
                // lit (and the mic hot) until the page is closed.
                stream.getTracks().forEach((track) => track.stop());
                this._recorder = null;
                this.recording = false;

                if (this._destroyed) return;

                if (Date.now() - startedAt < MIN_RECORDING_MS) {
                    this.voiceError = silentText;
                    return;
                }

                const blob = new Blob(chunks, { type: recorder.mimeType });
                if (blob.size > 0) this.transcribeBlob(blob);
            };

            this._recorder = recorder;
            this.recording = true;
            this.recordingSeconds = 0;

            try {
                recorder.start();
                startedAt = Date.now();
            } catch {
                // recording was already true, so without this the button stays stuck in
                // its recording state and the next toggle calls stop() on a recorder
                // that never started.
                stream.getTracks().forEach((track) => track.stop());
                this._recorder = null;
                this.recording = false;
                this.voiceError = failedText;
                return;
            }

            this._elapsedTimer = setInterval(() => { this.recordingSeconds++; }, 1000);
            this._stopTimer = setTimeout(() => this._recorder?.stop(), MAX_RECORDING_MS);
        },

        // Split out from onstop so the whole upload-and-insert path can be
        // driven with a fixture blob in a browser that has no microphone.
        async transcribeBlob(blob) {
            this.transcribing = true;
            this.voiceError = null;

            const body = new FormData();
            body.append('audio', blob, 'recording');

            try {
                const response = await pageRequest(transcribeUrl, { method: 'POST', body });

                if (! response.ok) {
                    const serverMessage = [422, 503].includes(response.status)
                        ? (await response.json().catch(() => null))?.message
                        : null;

                    this.voiceError = serverMessage || failedText;
                    return;
                }

                const text = (await response.json())?.text?.trim() ?? '';

                if (text === '') {
                    this.voiceError = silentText;
                    return;
                }

                this.editorScope()?.insertText(text);
            } catch {
                this.voiceError = failedText;
            } finally {
                this.transcribing = false;
            }
        },
    };
}
