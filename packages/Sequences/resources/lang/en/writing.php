<?php

declare(strict_types=1);

return [
    'button' => 'AI',
    'add' => 'Add an AI text',
    'instruction' => 'What should AI write?',
    'instruction_placeholder' => 'One sentence about their last order',
    'length' => 'Length',
    'sentence' => 'One sentence',
    'paragraph' => 'One paragraph',
    'insert' => 'Insert',
    'update' => 'Update',
    'required' => 'Say what AI should write.',
    'hint' => 'AI writes this for each person when the step comes due, from the facts in your CRM. A person reads it before the email leaves.',
    'cost' => 'Each text uses 1 AI credit.',
    'needs_reader' => 'An AI text needs a person who reads it, and nobody reads an automatic email before it leaves. Choose a draft for review or a reminder for this step.',
    'unwritten' => 'AI writes this text when the step comes due.',
    'wait' => 'AI is writing the text of this step. It is ready within a few minutes.',
    'ai_failed' => 'AI could not write the text of this step. Nothing was sent, and a failed text uses no credit. Check that the record holds what the text should be about, then check again. If it does, the AI service may be down: try again later.',
    'ai_credits' => 'This workspace has no AI credits left, so the text of this step is not written. Nothing was sent. Once there are credits again, check again.',
    'automatic' => 'Step :position holds an AI text, and nobody reads an automatic email before it leaves. Use a draft or a reminder for this step.',
    'body_only' => 'Step :position uses an AI text in the subject or with a fallback. An AI text belongs in the message and has no fallback.',
    'invalid' => 'An AI text needs an instruction of up to 1,000 characters and a length, sentence or paragraph. One email holds up to :max of them.',
];
