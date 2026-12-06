<?php

/* Tareas (CH-010): los mensajes propios de la API y las tarjetas de Sícala. La web tiene sus propias claves (tasks.* en web/src/i18n). */

return [
    'validation' => [
        'project_not_found' => 'Este proyecto no existe o no lo ves.',
        'assignee_cannot_see' => 'Esta persona no ve el proyecto, así que la tarea no puede ser suya.',
        'too_many_assignees' => 'Una tarea puede tener como máximo :max personas.',
    ],
    'status' => ['todo' => 'Por hacer', 'in_progress' => 'En curso', 'review' => 'En revisión', 'done' => 'Hecha'],
    'priority' => ['high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja'],
];
