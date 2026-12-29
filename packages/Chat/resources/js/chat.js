import '../css/chat-editor.css';
import { chatEditor } from './chat-editor';
import { chatAttachment } from './chat/attachment';
import { isKnownBlock } from './chat/blocks';
import { conversation } from './chat/conversation';
import { recordChipIcon } from './chat/icons';
import { renderMarkdown } from './chat/markdown';
import { modelPickerModule } from './chat/model-picker';
import { voiceRecorder } from './chat/voice';

window.renderMarkdown = renderMarkdown;

const registerChatComponents = () => {
    if (!window.Alpine) {
        return false;
    }
    window.Alpine.data('chatEditor', chatEditor);
    window.Alpine.data('voiceRecorder', voiceRecorder);
    window.Alpine.data('chatAttachment', chatAttachment);
    return true;
};

if (!registerChatComponents()) {
    document.addEventListener('alpine:init', registerChatComponents);
}

// The Blade views name these from inline scripts, which no bundler reads.
window.ChatModules = { conversation, isKnownBlock, recordChipIcon, modelPickerModule };
