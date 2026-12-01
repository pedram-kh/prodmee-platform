<?php

use Illuminate\Support\Facades\Schedule;

/*
| The schedule (P1-05, D9). Run by the image's `scheduler` role (php artisan schedule:work). Every
| task runs on one server only and never overlaps itself, so two scheduler containers do not run a
| task twice (C5). Each command has --dry-run and logs its counts.
*/

Schedule::command('scheduler:heartbeat')->everyMinute()->onOneServer()->withoutOverlapping();
Schedule::command('files:prune --limit=5000')->dailyAt('03:10')->onOneServer()->withoutOverlapping();
Schedule::command('auth:prune')->dailyAt('03:20')->onOneServer()->withoutOverlapping();
Schedule::command('notifications:prune')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
Schedule::command('jobs:prune-failed')->dailyAt('03:40')->onOneServer()->withoutOverlapping();
Schedule::command('sicala:prune --limit=500')->dailyAt('03:50')->onOneServer()->withoutOverlapping();
// CH-010 K5: "due tomorrow" in each assignee's time zone (from 08:00 local, once per task and due date).
Schedule::command('tasks:due-tomorrow')->hourly()->onOneServer()->withoutOverlapping();
