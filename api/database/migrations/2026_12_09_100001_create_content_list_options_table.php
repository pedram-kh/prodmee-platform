<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 run 3 (V4, Pedram 2026-12-07): the formats and genres writers choose from, managed by the
| platform admin. Scope P. The built-in options come from the Slate's config and have no row until
| the admin changes a list (the admin's action writes them, never a migration). Nothing is deleted:
| `hidden_at` takes an option out of the choices and keeps it on the stories that use it. Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_list_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 8);
            $table->string('code', 24);
            $table->boolean('builtin')->default(false);
            $table->string('name_en', 60)->nullable();
            $table->string('name_es', 60)->nullable();
            $table->integer('position');
            $table->timestampTz('hidden_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kind', 'code']);
        });

        DB::statement("ALTER TABLE content_list_options ADD CONSTRAINT content_list_options_kind_check CHECK (kind IN ('format', 'genre'))");
        // An added option always has both names; a built-in's null name is its translated label.
        DB::statement('ALTER TABLE content_list_options ADD CONSTRAINT content_list_options_names_check CHECK (builtin OR (name_en IS NOT NULL AND name_es IS NOT NULL))');
        DB::statement("ALTER TABLE content_list_options ADD CONSTRAINT content_list_options_code_check CHECK (code ~ '^[a-z0-9_]{1,24}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('content_list_options');
    }
};
