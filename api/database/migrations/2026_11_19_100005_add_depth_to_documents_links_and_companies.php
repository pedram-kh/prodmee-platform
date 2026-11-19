<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P2-05 additive columns and wider checks (no existing row is written; every existing row stays valid):
| - project_documents: eight more collections (pre-production buckets, dailies, shooting plans, post,
|   delivery; DB-4, DB-6, DB-9) and a nullable `pinned_at`, at most one pinned live document per project
|   and collection (DB-4: the current shooting plan).
| - project_links: a nullable `collection` (`post`, `delivery`; null = the general links; DB-6).
| - companies: `storage_quota_bytes`, null = the platform default (D-B6, TD-059).
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE project_documents DROP CONSTRAINT project_documents_collection_check');
        DB::statement("ALTER TABLE project_documents ADD CONSTRAINT project_documents_collection_check CHECK (collection IN ('pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery'))");
        Schema::table('project_documents', function (Blueprint $table) {
            $table->timestampTz('pinned_at')->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX project_documents_one_pinned ON project_documents (project_id, collection) WHERE pinned_at IS NOT NULL AND deleted_at IS NULL');

        Schema::table('project_links', function (Blueprint $table) {
            $table->string('collection', 16)->nullable();
        });
        DB::statement("ALTER TABLE project_links ADD CONSTRAINT project_links_collection_check CHECK (collection IS NULL OR collection IN ('post', 'delivery'))");

        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedBigInteger('storage_quota_bytes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('storage_quota_bytes');
        });
        DB::statement('ALTER TABLE project_links DROP CONSTRAINT project_links_collection_check');
        Schema::table('project_links', function (Blueprint $table) {
            $table->dropColumn('collection');
        });
        DB::statement('DROP INDEX project_documents_one_pinned');
        Schema::table('project_documents', function (Blueprint $table) {
            $table->dropColumn('pinned_at');
        });
        DB::statement('ALTER TABLE project_documents DROP CONSTRAINT project_documents_collection_check');
        DB::statement("ALTER TABLE project_documents ADD CONSTRAINT project_documents_collection_check CHECK (collection IN ('pitch_deck', 'scripts', 'bible', 'budget', 'general'))");
    }
};
