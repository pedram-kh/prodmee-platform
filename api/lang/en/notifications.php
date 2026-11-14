<?php

return [
    'mail' => [
        'button' => 'Open Prodmee',
        'footer' => 'You can choose which notifications you get by email in your notification settings.',
        'invitation_accepted' => ['subject' => ':actor joined :company', 'line' => ':actor accepted your invitation to :company.'],
        'role_changed' => ['subject' => 'Your role in :company changed', 'line' => 'Your role in :company is now :role.'],
        'membership_disabled' => ['subject' => 'Your access to :company was disabled', 'line' => 'Your access to :company was disabled. Ask an owner or admin if you think this is a mistake.'],
        'membership_enabled' => ['subject' => 'Your access to :company is back', 'line' => 'Your access to :company was enabled again.'],
        'added_to_company' => ['subject' => 'You were added to :company', 'line' => 'You were added to :company as :role.'],
        'sicala_usage_warning' => ['subject' => ':company has used 80% of its Sícala budget', 'line' => ':company has used 80% of this month\'s Sícala budget. Owners and admins can see the usage and change the cap in Settings → Sícala.'],
    ],
];
