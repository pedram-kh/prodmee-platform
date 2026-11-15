<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A project's links (P2-01, D7): an optional label and an http(s) URL, in the order they were added
| (position; no reorder control yet). Removed links are kept (soft delete).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->string('label', 120)->nullable();
            $table->string('url', 2048);
            $table->integer('position');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'project_id', 'position']);
            $table->foreign(['company_id', 'project_id'], 'project_links_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE project_links ADD CONSTRAINT project_links_url_check CHECK (url ~* '^https?://')");
    }

    public function down(): void
    {
        Schema::dropIfExists('project_links');
    }
};
