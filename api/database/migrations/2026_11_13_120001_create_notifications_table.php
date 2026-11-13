<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| In-app notifications (P1-05, D5, P15 = A): owned by the recipient (scope U). The company a
| notification concerns is a named reference, about_company_id, never company_id (tenancy contract
| 8). `data` holds ids and codes only; names are resolved when shown.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('about_company_id')->nullable()->constrained('companies');
            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->string('type', 48);
            $table->jsonb('data')->default('{}');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        DB::statement('CREATE INDEX notifications_unread ON notifications (user_id) WHERE read_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
