<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 1): a writer's story materials are user files of the new collection `story_document`, as
| company files took documents in P2-01: the collection check gains the value; the declared and
| detected types widen to 100 characters (an Office type is 71); a user file keeps the name it was
| uploaded under (a material opens and downloads under its own name) and the document worker's
| SHA-256 of its bytes, as company files do. Structure only: the new columns are nullable, a wider varchar is a catalogue change, and the check is only re-validated
| against the existing rows (all `profile_photo`). No existing row is written.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE user_files DROP CONSTRAINT user_files_collection_check');
        DB::statement("ALTER TABLE user_files ADD CONSTRAINT user_files_collection_check CHECK (collection IN ('profile_photo', 'story_document'))");

        Schema::table('user_files', function (Blueprint $table) {
            $table->string('declared_type', 100)->change();
            $table->string('mime_type', 100)->nullable()->change();
            $table->string('original_name', 200)->nullable();
            $table->char('checksum', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_files', function (Blueprint $table) {
            $table->dropColumn(['original_name', 'checksum']);
        });
        DB::statement('ALTER TABLE user_files DROP CONSTRAINT user_files_collection_check');
        DB::statement("ALTER TABLE user_files ADD CONSTRAINT user_files_collection_check CHECK (collection IN ('profile_photo'))");
    }
};
