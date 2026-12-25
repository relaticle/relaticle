<?php

declare(strict_types=1);

return [
    'new_unnamed' => 'New conversation. Outlook had not linked the earlier email after one day.',
    'new_unavailable' => 'New conversation. The earlier email is not in this mailbox.',
    'unsubscribe' => [
        'default' => 'Unsubscribe from these emails',
        'short' => 'Unsubscribe',
        'polite' => 'If you’d rather not hear from me, unsubscribe here',
        'person' => 'Not the right person? Unsubscribe',
    ],
    'address' => [
        'title' => 'Sequences',
        'description' => 'What every email of a sequence ends with.',
        'label' => 'Postal address',
        'help' => 'Optional. It stands under the unsubscribe link of every email a sequence sends. US law asks for one in marketing email. Emails that are already prepared stay as they are.',
    ],
    'files' => 'Files',
    'too_many' => 'One email can hold up to :files files.',
    'not_image' => 'Not added: :files. Add a JPG, PNG, GIF or WebP image.',
    'upload_failed' => 'The file did not arrive. Check your connection and try again.',
    'files_gone' => 'A file or image of step :position is gone. Remove it and add it again.',
    'files_too_large' => 'The files of step :position are too large for :provider. Each file must be under :max, and all files together under :total.',
    'editor' => [
        'strike' => 'Strikethrough',
        'link' => 'Link',
        'link_address' => 'Link address',
        'link_apply' => 'Apply',
        'link_remove' => 'Remove link',
        'link_invalid' => 'Enter a web address such as acme.com, or an email address.',
        'bullets' => 'Bulleted list',
        'numbers' => 'Numbered list',
        'image' => 'Image',
        'file' => 'File',
        'remove_file' => 'Remove :name',
        'uploading' => 'Uploading',
        'same_conversation' => 'Same conversation',
        'signature' => 'Signature of the sending mailbox',
    ],
    'settings' => [
        'heading' => 'Emails',
        'conversation' => 'One conversation',
        'conversation_hint' => 'Each email answers the one before it, with “Re:” and the first subject. Turn it off to give every email its own subject.',
        'signature' => 'Signature',
        'signature_hint' => 'Adds the default signature of the mailbox that sends the email.',
        'unsubscribe' => 'Unsubscribe link',
        'unsubscribe_hint' => 'Every email Relaticle sends for this sequence ends with this link. The postal address from the workspace settings stands under it.',
    ],
];
