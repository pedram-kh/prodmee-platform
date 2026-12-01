<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A person's calendar subscribe link (CH-010 T6): scope C, one per person per company (T6a). The
| token is stored only as its SHA-256 (the lookup, X12) and an encrypted copy (to show the link
| again); never plain (T6b). `last_used_at` is when it was last read, written after setter S9 has
| ended; no address, no user agent (K3). It goes with the membership (cascade).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_feeds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('user_id');
            $table->string('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->boolean('include_tasks')->default(false);
            $table->timestampTz('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            $table->foreign(['company_id', 'user_id'], 'calendar_feeds_member_fk')
                ->references(['company_id', 'user_id'])->on('company_user')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_feeds');
    }
};
