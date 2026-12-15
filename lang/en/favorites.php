<?php

declare(strict_types=1);

return [
    'group' => 'Favorites',
    'actions' => [
        'add' => 'Add to favorites',
        'remove' => 'Remove from favorites',
        'move' => 'Move favorite to',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
        'menu' => ':name options',
        'no_folder' => 'No folder',
        'new_folder' => 'New folder',
    ],
    'folders' => [
        'name' => 'Name',
        'rename' => 'Rename',
        'delete' => 'Delete folder',
        'delete_body' => 'The favorites in this folder move to the top level of the list.',
        'menu' => 'Folder options',
        'empty' => 'No items',
        'limit' => 'You can have up to :max folders.',
    ],
];
