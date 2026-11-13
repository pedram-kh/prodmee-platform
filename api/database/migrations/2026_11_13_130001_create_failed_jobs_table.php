<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Laravel's failed jobs (P1-05, plan T2): config/queue.php sends failed jobs here ('database-uuids'),
| but the table did not exist, so a job that exhausted its tries could not be recorded. Laravel's
| own shape (bigint id, uuid). Payloads can hold an email (a sign-in code job): pruned after 7 days
| by jobs:prune-failed.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
    }
};
