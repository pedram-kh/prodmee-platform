<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's distribution list (P2-05, DB-5 = A, DB-7 = A, DB-8 = A): cast, crew and other contacts
| to notify by a draft in the person's own mail program. The owner company only (never a partner).
| The email is optional, unique per project (ignoring case) among live rows. `audience_group`, not
| `group` (a reserved word). Contacts are people outside the platform (pii-map, D-B5). Removal is soft.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distribution_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->string('name', 160);
            $table->string('email', 254)->nullable();
            $table->string('audience_group', 8);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'project_id', 'audience_group']);
            $table->foreign(['company_id', 'project_id'], 'distribution_contacts_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE distribution_contacts ADD CONSTRAINT distribution_contacts_group_check CHECK (audience_group IN ('cast', 'crew', 'other'))");
        DB::statement('CREATE UNIQUE INDEX distribution_contacts_email_unique ON distribution_contacts (project_id, lower(email)) WHERE email IS NOT NULL AND deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_contacts');
    }
};
