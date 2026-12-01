<?php

/* El calendario (CH-010): los mensajes de la API y las etiquetas de Sícala. La web tiene sus propias claves (calendar.* en web/src/i18n). */

return [
    'validation' => [
        'project_not_found' => 'Este proyecto no existe o no lo ves.',
        'invitee_cannot_see' => 'Esta persona no ve el proyecto, así que no se la puede invitar.',
        'too_long' => 'Un evento dura como máximo 31 días (con hora) o un año (todo el día).',
        'range_too_long' => 'Pide como máximo 62 días cada vez.',
        'bad_span' => 'El evento debe terminar después de empezar.',
    ],
    // Part C: the subscribe link's calendar name and a task's due date in it.
    'feed' => ['name' => 'Prodmee · :company', 'task' => 'Vence la tarea: :title'],
    'types' => ['meeting' => 'Reunión', 'shoot' => 'Rodaje', 'deadline' => 'Fecha límite', 'delivery' => 'Entrega', 'callback' => 'Callback', 'other' => 'Otro'],
];
