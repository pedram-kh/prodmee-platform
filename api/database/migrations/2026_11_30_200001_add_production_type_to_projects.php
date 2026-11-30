<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| CH-009 F11a (Pedram 2026-11-30): a project's production type, Proprietary, Co-production or Service.
| Additive: NOT NULL with a default, which Postgres 16 adds without rewriting a row; this migration
| writes no row. Projects shared with a partner today are set to Co-production by the separate
| command `projects:production-type` (--dry-run first), never here.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('production_type', 20)->default('proprietary');
        });
        DB::statement("alter table projects add constraint projects_production_type_check check (production_type in ('proprietary', 'coproduction', 'service'))");
    }

    public function down(): void
    {
        DB::statement('alter table projects drop constraint if exists projects_production_type_check');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('production_type');
        });
    }
};
