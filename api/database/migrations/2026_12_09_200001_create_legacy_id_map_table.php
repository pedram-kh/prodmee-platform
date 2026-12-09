<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| LEGACY-01 (MIGRATION-PLAN §3, 03-DATA-MODEL §14): one row per old-platform row the `legacy:import`
| command wrote (or matched), so a re-run skips it and a failed run resumes. Read at runtime by the
| public showcase page (M5, ruling Q13): an old link /s/<token>/<old integer id> finds its project.
| Scope C: every row belongs to the import company. Ids and table names only, no personal data.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_id_map', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            // The old table (`projects`, `users`, …) and its row id as text (old ids are integers).
            $table->string('legacy_table', 40);
            $table->string('legacy_id', 40);
            // The new table and row it became (`users` rows are platform rows, matched or created).
            $table->string('new_table', 40);
            $table->uuid('new_id');
            // The export it came from: the files' common suffix (for example 202612081957).
            $table->string('source_export', 40);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'legacy_table', 'legacy_id']);
            $table->index(['company_id', 'new_table', 'new_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_id_map');
    }
};
