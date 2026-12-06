<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 2): the story a project came from when a deal was accepted (P8 = A). Nullable: every
| existing project keeps null (a new nullable column with no default writes no row). Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignUuid('story_id')->nullable()->constrained('stories')->restrictOnDelete();
            $table->index('story_id');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('story_id');
        });
    }
};
