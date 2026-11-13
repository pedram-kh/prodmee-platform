<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A company's audit record (P1-05, D2; the C-or-P rule): company-owned, behind the fail-closed scope.
| Append-only: triggers (next migration) refuse UPDATE, DELETE and TRUNCATE. No updated_at.
| Foreign keys to users have no ON DELETE action: a cascade would be an UPDATE the trigger refuses;
| accounts are anonymised, never deleted. Rows hold ids and codes only (properties validated per event).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_activity', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->string('event', 64);
            $table->string('subject_type', 32)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->jsonb('properties')->default('{}');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'event']);
            $table->index(['company_id', 'actor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_activity');
    }
};
