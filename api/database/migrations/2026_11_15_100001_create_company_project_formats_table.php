<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A company's own project formats (P2-01, C7; addendum A2): scope C. A project refers to one by
| (company_id, id), so it can never reach another company's option, and an option in use cannot be
| deleted (on delete restrict, in the projects migration). The name is shown as typed in every
| language; hidden_at stops offering it for new choices.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_project_formats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('name', 60);
            $table->timestamp('hidden_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX company_project_formats_name_unique ON company_project_formats (company_id, lower(name))');
        DB::statement('ALTER TABLE company_project_formats ADD CONSTRAINT company_project_formats_name_check CHECK (name = btrim(name) AND char_length(name) BETWEEN 1 AND 60)');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_project_formats');
    }
};
