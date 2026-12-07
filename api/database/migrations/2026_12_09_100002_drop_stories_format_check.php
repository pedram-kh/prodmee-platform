<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| P4 run 3 (V4): a story's format may be an option the platform admin added, so the database check
| that pinned it to the eight built-in codes goes; the application validates against the content
| lists (ContentLists). The column stays string(24). Structure only: no row is read or written.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stories DROP CONSTRAINT IF EXISTS stories_format_check');
    }

    public function down(): void
    {
        $formats = "'series', 'film', 'vertical', 'reality', 'docuseries', 'docufollow', 'documentary', 'other'";
        DB::statement("ALTER TABLE stories ADD CONSTRAINT stories_format_check CHECK (format IN ($formats))");
    }
};
