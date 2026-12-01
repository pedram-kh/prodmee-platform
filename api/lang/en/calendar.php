<?php

/* The calendar (CH-010): the API's own messages and Sícala's labels. The web has its own keys (calendar.* in web/src/i18n). */

return [
    'validation' => [
        'project_not_found' => 'This project does not exist, or you do not see it.',
        'invitee_cannot_see' => 'This person does not see the project, so they cannot be invited.',
        'too_long' => 'An event can last at most 31 days (timed) or a year (all day).',
        'range_too_long' => 'Ask for at most 62 days at a time.',
        'bad_span' => 'The event must end after it starts.',
    ],
    // Part C: the subscribe link's calendar name and a task's due date in it.
    'feed' => ['name' => 'Prodmee · :company', 'task' => 'Task due: :title'],
    'types' => ['meeting' => 'Meeting', 'shoot' => 'Shoot', 'deadline' => 'Deadline', 'delivery' => 'Delivery', 'callback' => 'Callback', 'other' => 'Other'],
];
