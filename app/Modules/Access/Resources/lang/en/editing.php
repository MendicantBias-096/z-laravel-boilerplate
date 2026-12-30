<?php

declare(strict_types=1);

return [
    'someone' => 'Someone else',
    'here' => ':name has it open too',
    'saved' => ':name just saved :fields.',
    'saved_by_me' => 'You just saved :fields in another window.',
    'bring' => 'See what is new',
    'brought' => 'You are up to date',
    'brought_desc' => 'What you changed is still unsaved.',
    'brought_clash' => 'You also changed :fields. You choose which one stays when you save.',

    'fields' => [
        'username' => 'the username',
        'email' => 'the email',
        'first_name' => 'the first name',
        'last_name' => 'the last name',
        'is_active' => 'the status',
        'role' => 'the role',
        'extras' => 'the extra permissions',
        'display_name' => 'the name of the role',
        'permissions' => 'the permissions',
        'permission' => 'the ":permission" permission',
    ],

    'values' => [
        'empty' => 'Empty',
        'no_role' => 'No role',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'without' => 'Does not have it',
        'no_expiry' => 'No expiry',
        'until' => 'Until :date',
    ],

    'clash' => [
        'title' => ':name also changed :field',
        'title_own' => 'You had already changed :field',
        'left' => ':name left',
        'you_left' => 'You saved',
        'you_wrote' => 'You entered',
        'unsaved' => 'unsaved',
        'before' => 'When you opened it, it said: :value',
        'remaining' => '{1} One more change to decide after this.|[2,*] :count more changes to decide after this.',
        'keep_editing' => 'Keep editing',
        'take' => 'Keep what :name saved',
        'take_saved' => 'Keep what is saved',
        'keep_mine' => 'Save mine',
        'stayed' => 'What was saved stays',
        'stayed_desc' => 'You had nothing else to save.',
    ],
];
