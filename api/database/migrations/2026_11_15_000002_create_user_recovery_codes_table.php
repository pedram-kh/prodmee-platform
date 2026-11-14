<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Recovery codes for a platform admin's second factor (P1-07, D5; P7 = A). Scope U. Only an HMAC of
| each code is stored (C1); a code is spent by one conditional UPDATE, so it works once.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_recovery_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hmac', 64);
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'code_hmac']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_recovery_codes');
    }
};
