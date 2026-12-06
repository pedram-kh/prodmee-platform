<?php

/* Tasks (CH-010): the API's own messages and Sícala's cards. The web has its own keys (tasks.* in web/src/i18n). */

return [
    'validation' => [
        'project_not_found' => 'This project does not exist, or you do not see it.',
        'assignee_cannot_see' => 'This person does not see the project, so the task cannot be theirs.',
        'too_many_assignees' => 'A task can have at most :max people.',
    ],
    'status' => ['todo' => 'To do', 'in_progress' => 'In progress', 'review' => 'Review', 'done' => 'Done'],
    'priority' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
];
