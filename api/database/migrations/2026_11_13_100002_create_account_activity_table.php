<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A person's own security record (P1-05, D2): sign-ins, sign-outs, account and profile events.
| Append-only (triggers); no IP address or device (P3 = A): rows hold ids and codes only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_activity', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->string('event', 64);

            $table->jsonb('properties')->default('{}');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_activity');
    }
};
