<?php

return [
    'mail' => [
        'button' => 'Abrir Prodmee',
        'footer' => 'Puedes elegir qué notificaciones recibes por correo en tus ajustes de notificaciones.',
        'invitation_accepted' => ['subject' => ':actor se unió a :company', 'line' => ':actor aceptó tu invitación a :company.'],
        'role_changed' => ['subject' => 'Tu rol en :company ha cambiado', 'line' => 'Tu rol en :company ahora es :role.'],
        'membership_disabled' => ['subject' => 'Se desactivó tu acceso a :company', 'line' => 'Se desactivó tu acceso a :company. Pregunta a un propietario o administrador si crees que es un error.'],
        'membership_enabled' => ['subject' => 'Has recuperado el acceso a :company', 'line' => 'Se reactivó tu acceso a :company.'],
        'added_to_company' => ['subject' => 'Te añadieron a :company', 'line' => 'Te añadieron a :company como :role.'],
        'company_suspended' => ['subject' => ':company fue suspendida', 'line' => 'Prodmee suspendió :company. Sus miembros no pueden abrirla hasta que se reactive. Contacta con Prodmee si crees que es un error.'],
        'company_reactivated' => ['subject' => ':company vuelve a estar activa', 'line' => 'Prodmee reactivó :company. Sus miembros pueden abrirla de nuevo.'],
        'member_left' => ['subject' => ':actor dejó :company', 'line' => ':actor dejó :company.'],
        'added_to_project' => ['subject' => ':actor te añadió a un proyecto en :company', 'line' => ':actor te añadió a un proyecto en :company. Abre Prodmee para verlo.'],
        'coproduction_invited' => ['subject' => ':company invitó a tu empresa a coproducir un proyecto', 'line' => ':actor de :company invitó a tu empresa a coproducir un proyecto. Sus propietarios y administradores pueden aceptarlo o rechazarlo en Prodmee.'],
        'coproduction_accepted' => ['subject' => ':company aceptó tu invitación de coproducción', 'line' => ':actor de :company aceptó la invitación para coproducir tu proyecto.'],
        'coproduction_declined' => ['subject' => 'Se rechazó una invitación de coproducción', 'line' => 'La empresa que invitaste rechazó coproducir tu proyecto.'],
        'coproduction_removed' => ['subject' => ':company terminó una coproducción contigo', 'line' => ':actor de :company terminó el acceso de tu empresa a un proyecto que comparte contigo.'],
        'coproduction_left' => ['subject' => ':company dejó una coproducción', 'line' => ':actor de :company terminó su coproducción de tu proyecto.'],
        'coproduction_archived' => ['subject' => ':company archivó un proyecto compartido', 'line' => ':actor de :company archivó un proyecto que comparte contigo. Puedes seguir leyéndolo.'],
        'coproduction_restored' => ['subject' => ':company restauró un proyecto compartido', 'line' => ':actor de :company restauró un proyecto que comparte contigo.'],
        'sicala_usage_warning' => ['subject' => ':company ha usado el 80 % de su presupuesto de Sícala', 'line' => ':company ha usado el 80 % del presupuesto de Sícala de este mes. Los propietarios y administradores pueden ver el uso y cambiar el límite en Ajustes → Sícala.'],
    ],
];
