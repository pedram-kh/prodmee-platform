<?php

/*
| Notification types and their defaults (P1-05, D5, D6, P7 = A): in-app on for every type; email
| on except invitation_accepted. Retention for notifications:prune (P12 = A).
*/
return [
    'types' => [
        'invitation_accepted' => ['in_app' => true, 'email' => false],
        'role_changed' => ['in_app' => true, 'email' => true],
        'membership_disabled' => ['in_app' => true, 'email' => true],
        'membership_enabled' => ['in_app' => true, 'email' => true],
        'added_to_company' => ['in_app' => true, 'email' => true],
        'sicala_usage_warning' => ['in_app' => true, 'email' => true],
        'company_suspended' => ['in_app' => true, 'email' => true],
        'company_reactivated' => ['in_app' => true, 'email' => true],
        'member_left' => ['in_app' => true, 'email' => false],
        'added_to_project' => ['in_app' => true, 'email' => true],
        'added_to_group' => ['in_app' => true, 'email' => true],
        // CH-010 (P4 = A): in-app on; email on but sent only while mail.outbound is on.
        'task_assigned' => ['in_app' => true, 'email' => true],
        'task_due_tomorrow' => ['in_app' => true, 'email' => true],
        'task_commented' => ['in_app' => true, 'email' => true],
        'task_assignee_lost_access' => ['in_app' => true, 'email' => false],
        'event_invited' => ['in_app' => true, 'email' => true],
        'coproduction_invited' => ['in_app' => true, 'email' => true],
        'coproduction_accepted' => ['in_app' => true, 'email' => true],
        'coproduction_declined' => ['in_app' => true, 'email' => false],
        'coproduction_removed' => ['in_app' => true, 'email' => true],
        'coproduction_left' => ['in_app' => true, 'email' => true],
        'coproduction_archived' => ['in_app' => true, 'email' => false],
        'coproduction_restored' => ['in_app' => true, 'email' => false],
        // P3: the greenlight committee.
        'greenlight_vote_needed' => ['in_app' => true, 'email' => true],
        'greenlight_decided' => ['in_app' => true, 'email' => true],
        'greenlight_needs_development' => ['in_app' => true, 'email' => false],
        'greenlight_approver_named' => ['in_app' => true, 'email' => true],
        'greenlight_committee_added' => ['in_app' => true, 'email' => true],
        'content_story_unpublished' => ['in_app' => true, 'email' => true],
        'content_offer_received' => ['in_app' => true, 'email' => true],
        'content_offer_countered' => ['in_app' => true, 'email' => true],
        'content_offer_revised' => ['in_app' => true, 'email' => true],
        'content_offer_accepted' => ['in_app' => true, 'email' => true],
        'content_offer_declined' => ['in_app' => true, 'email' => true],
        'content_offer_withdrawn' => ['in_app' => true, 'email' => false],
        'content_offer_frozen' => ['in_app' => true, 'email' => true],
        'content_access_requested' => ['in_app' => true, 'email' => true],
        'content_access_granted' => ['in_app' => true, 'email' => true],
        'content_access_declined' => ['in_app' => true, 'email' => false],
    ],

    'retention' => [
        'read_days' => 90,
        'unread_days' => 365,
    ],
];
