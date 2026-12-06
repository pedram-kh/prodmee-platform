<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 2): a company's request to see a story's gated materials, and the writer's answer (one
| table for requests and grants, P4 = A). Scope C: the company's own row; the writer reads it only
| through tenancy X2 and answers it only inside setter S10. Whole story (no per-document grant), no
| expiry. `acknowledged_at`: the requester ticked the confidentiality box (P4). One live row
| (pending or granted) per company and story; a declined or revoked company may ask again.
| Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_access_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('story_id')->constrained('stories')->restrictOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('pending');
            $table->timestampTz('acknowledged_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'story_id']);
            $table->index(['story_id', 'status']);
        });

        DB::statement("ALTER TABLE story_access_requests ADD CONSTRAINT story_access_requests_status_check CHECK (status IN ('pending', 'granted', 'declined', 'revoked'))");
        DB::statement("CREATE UNIQUE INDEX story_access_requests_live ON story_access_requests (company_id, story_id) WHERE status IN ('pending', 'granted')");
    }

    public function down(): void
    {
        Schema::dropIfExists('story_access_requests');
    }
};
