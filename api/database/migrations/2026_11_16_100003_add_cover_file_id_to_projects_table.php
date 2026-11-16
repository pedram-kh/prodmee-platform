<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A project's cover (P2-03, D8, D13): an image file of the project's own company. Restrict: the action
| clears it before the file is removed. Structure only; every existing project has none.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->uuid('cover_file_id')->nullable();
            $table->foreign(['company_id', 'cover_file_id'], 'projects_cover_file_fk')
                ->references(['company_id', 'id'])->on('company_files')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropForeign('projects_cover_file_fk');
            $table->dropColumn('cover_file_id');
        });
    }
};
