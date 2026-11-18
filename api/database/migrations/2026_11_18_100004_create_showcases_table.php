<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Showcases (P2-04, DA-T1, DA-T14, QA7, QA8, QA9, C1, C2): several of the company's own projects
| behind one link. The token as for share links (hash and encrypted copy). Documents off by default
| (C1). Removal is soft (STANDARDS §2.5); a deleted showcase's token stops at once (X6a reads only
| rows with deleted_at null).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->string('title', 120);
            $table->string('note', 500)->nullable();
            $table->boolean('share_documents')->default(false);
            $table->timestampTz('expires_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestampTz('last_viewed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showcases');
    }
};
