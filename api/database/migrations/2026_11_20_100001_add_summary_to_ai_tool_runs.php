<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| P2-06 C-S1 (C6, Pedram's ruling 2026-11-20): the confirmation card as the server rendered it when the
| change was proposed (label => value, old → new), so a decided card still shows what was asked.
| Nullable: existing rows keep null and their card is rendered from the arguments as before. No
| existing row is written.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (['company_ai_tool_runs', 'user_ai_tool_runs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->jsonb('summary')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['company_ai_tool_runs', 'user_ai_tool_runs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('summary');
            });
        }
    }
};
