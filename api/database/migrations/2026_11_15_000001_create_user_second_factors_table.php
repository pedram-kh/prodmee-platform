<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A platform admin's second factor (P1-07, D5; P4 = A, our own RFC 6238). Scope U. The secret is
| encrypted with APP_KEY and never returned after enrolment (C1). Enrolment is possible only while
| an operator has opened it (P6). The attempt counter, the lockout and the last accepted time step
| are updated in single SQL statements (C1).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_second_factors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('secret_encrypted')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('enrolment_open_until')->nullable();
            $table->bigInteger('last_step')->nullable();
            $table->smallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_second_factors');
    }
};
