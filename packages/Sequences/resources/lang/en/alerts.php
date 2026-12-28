<?php

declare(strict_types=1);

return [
    'run' => [
        'pending' => 'Decide whether :record can start',
        'approval_needed' => 'Approve the email for :record',
        'review_needed' => 'Review a step for :record',
        'match_needed' => 'Answer a question about :record',
        'automation_held' => 'A step for :record is on hold',
        'failed' => 'A step for :record failed',
    ],
    'runs' => ':count recipient needs a decision|:count recipients need a decision',
    'proposals' => ':count record is proposed for this sequence|:count records are proposed for this sequence',
    'review' => 'Review',
];
