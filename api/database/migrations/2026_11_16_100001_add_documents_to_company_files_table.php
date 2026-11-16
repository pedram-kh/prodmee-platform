<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P2-03 (D13, P1): company files also hold a project's cover and its documents. Structure only; no row
| is written and every existing row (`company_logo`) stays valid.
| - the collection check gains `project_cover` and `project_document` (the kind of a document,
|   pitch deck or script…, is on its project_documents link);
| - `original_name` (the uploaded name, cleaned) and `checksum` (SHA-256 of the stored object);
| - `declared_type` and `mime_type` widened to 100 (Office MIME types are up to 73 characters);
| - unique (company_id, id), so a link and a cover can refer to a file of their own company.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE company_files DROP CONSTRAINT company_files_collection_check');
        DB::statement("ALTER TABLE company_files ADD CONSTRAINT company_files_collection_check CHECK (collection IN ('company_logo', 'project_cover', 'project_document'))");

        Schema::table('company_files', function (Blueprint $table) {
            $table->string('declared_type', 100)->change();
            $table->string('mime_type', 100)->nullable()->change();
            $table->string('original_name', 200)->nullable();
            $table->char('checksum', 64)->nullable();
            $table->unique(['company_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('company_files', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'id']);
            $table->dropColumn(['original_name', 'checksum']);
        });
        DB::statement('ALTER TABLE company_files DROP CONSTRAINT company_files_collection_check');
        DB::statement("ALTER TABLE company_files ADD CONSTRAINT company_files_collection_check CHECK (collection IN ('company_logo'))");
    }
};
