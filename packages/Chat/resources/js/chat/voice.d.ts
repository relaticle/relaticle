export type VoiceRecorder = {
    recording: boolean;
    transcribing: boolean;
    voiceError: string | null;
    recordingElapsed(): string;
    toggleRecording(): Promise<void>;
};

export function voiceRecorder(options: { findEditor?: () => unknown; [option: string]: unknown }): VoiceRecorder;
