<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sícala conversations, owned by a company (scope C) (P1-06, D7; the C-or-P rule). user_id is the owner: the only
| person who reads or continues it (404 for anyone else). Soft-deleted, then removed for good by
| sicala:prune after 30 days (P9 = A).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_ai_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('door', 16);
            $table->string('title', 120)->nullable();
            $table->string('title_source', 16)->nullable();
            $table->string('status', 24)->default('idle');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'user_id', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_ai_conversations');
    }
};
