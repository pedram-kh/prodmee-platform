<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Platform-wide changes that belong to no company and no person, such as a global feature flag
| (P1-05, P4 = A). Append-only (triggers); read by the admin console (P1-07).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_activity', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->string('event', 64);
            $table->string('subject_type', 32)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->jsonb('properties')->default('{}');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_activity');
    }
};
