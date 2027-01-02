<?php

declare(strict_types=1);

return [
    'replied' => ':person replied',
    'open' => 'View',
    'found_yours' => 'Found in your :mailbox. Sent :time.',
    'found_theirs' => 'Found in the :mailbox of :name. Sent :time.',
    'sent_here' => 'Sent from Relaticle :time.',
    'ask' => [
        'new_email' => 'Is this about the sequence?',
        'reply' => 'Does this count as a reply?',
        'meeting' => 'Does this meeting belong to this run?',
        'bounce' => 'Did the email bounce for good?',
    ],
    'new_email_hint' => 'This person wrote a new email instead of replying. The run is paused until you decide.',
    'yes' => 'Yes. End the run',
    'yes_bounce' => 'Yes. Stop emailing this address',
    'no' => 'No. Keep going',
    'deadline' => 'Without an answer, the run ends on :date.',
    'away' => 'Out of office. The run goes on by itself on :date.',
    'away_until' => 'Until :date',
    'unanswered' => 'Nobody answered the question in time',
];
