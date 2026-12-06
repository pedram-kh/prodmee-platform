<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 2): a company's interest in a story (P5 = A): one row per company, written when it first
| requests access or makes an offer. Scope C. The writer sees only the count (tenancy X2), never
| which companies. Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_interest', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('story_id')->constrained('stories')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['company_id', 'story_id']);
            $table->index('story_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_interest');
    }
};
