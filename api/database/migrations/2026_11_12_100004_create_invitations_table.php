<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Invitations to a company (03-DATA-MODEL §3, P1-02). Company-owned.
| Beyond the data model (P4 = A): revoked_at, last_sent_at, send_count; token_hash is null until the
| mail job generates the token (SHA-256 of 32 random bytes; plan T3).
| At most one live (not accepted, not revoked) invitation per email per company.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('email', 254);
            $table->string('role', 16);
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedSmallInteger('send_count')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });

        DB::statement('ALTER TABLE invitations ADD CONSTRAINT invitations_email_lowercase CHECK (email = lower(email))');
        DB::statement("ALTER TABLE invitations ADD CONSTRAINT invitations_role_check CHECK (role IN ('owner', 'admin', 'member', 'external'))");
        DB::statement('CREATE UNIQUE INDEX invitations_one_live_per_email ON invitations (company_id, email) WHERE accepted_at IS NULL AND revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
