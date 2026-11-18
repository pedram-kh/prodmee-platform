<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A company's buyers (P2-04, QA2, DA-T12): platforms, broadcasters and distributors it pitches to,
| with one contact. Company content; the contact is a person outside the platform (pii-map). One
| live buyer per platform name in a company, ignoring case. Removal is soft (STANDARDS §2.5, C2),
| and refused while the buyer has live pitches (QA11, in code).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('platform', 120);
            $table->string('contact', 120)->nullable();
            $table->string('contact_role', 120)->nullable();
            $table->string('territory', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'platform']);
        });

        DB::statement('CREATE UNIQUE INDEX buyers_company_platform_unique ON buyers (company_id, lower(platform)) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE buyers ADD CONSTRAINT buyers_notes_length CHECK (notes IS NULL OR char_length(notes) <= 2000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('buyers');
    }
};
