<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Memberships: a role per user per company (03-DATA-MODEL §3, P1-02). Company-owned. The row is
| created at acceptance as active; `invited` is allowed by the data model but unused (P5 = A).
| No cascades: deleting a company or a user with memberships fails loudly (STANDARDS §2.5).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_user', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 16);
            $table->string('job_title', 120)->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            $table->index('user_id');
        });

        DB::statement("ALTER TABLE company_user ADD CONSTRAINT company_user_role_check CHECK (role IN ('owner', 'admin', 'member', 'external'))");
        DB::statement("ALTER TABLE company_user ADD CONSTRAINT company_user_status_check CHECK (status IN ('invited', 'active', 'disabled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user');
    }
};
