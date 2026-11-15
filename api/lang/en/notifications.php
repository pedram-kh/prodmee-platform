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
        'company_suspended' => ['subject' => ':company was suspended', 'line' => 'Prodmee suspended :company. Its members cannot open it until it is reactivated. Contact Prodmee if you think this is a mistake.'],
        'company_reactivated' => ['subject' => ':company is active again', 'line' => 'Prodmee reactivated :company. Its members can open it again.'],
        'member_left' => ['subject' => ':actor left :company', 'line' => ':actor left :company.'],
        'added_to_project' => ['subject' => ':actor added you to a project in :company', 'line' => ':actor added you to a project in :company. Open Prodmee to see it.'],
        'coproduction_invited' => ['subject' => ':company invited you to co-produce a project', 'line' => ':actor of :company invited your company to co-produce a project. Your owners and admins can accept or decline it in Prodmee.'],
        'coproduction_accepted' => ['subject' => ':company accepted your co-production invitation', 'line' => ':actor of :company accepted the invitation to co-produce your project.'],
        'coproduction_declined' => ['subject' => 'A co-production invitation was declined', 'line' => 'The company you invited declined to co-produce your project.'],
        'coproduction_removed' => ['subject' => ':company ended a co-production with you', 'line' => ':actor of :company ended your company\'s access to a project it shares with you.'],
        'coproduction_left' => ['subject' => ':company left a co-production', 'line' => ':actor of :company ended its co-production of your project.'],
        'coproduction_archived' => ['subject' => ':company archived a shared project', 'line' => ':actor of :company archived a project it shares with you. You can still read it.'],
        'coproduction_restored' => ['subject' => ':company restored a shared project', 'line' => ':actor of :company restored a project it shares with you.'],
        'sicala_usage_warning' => ['subject' => ':company has used 80% of its Sícala budget', 'line' => ':company has used 80% of this month\'s Sícala budget. Owners and admins can see the usage and change the cap in Settings → Sícala.'],
    ],
];
