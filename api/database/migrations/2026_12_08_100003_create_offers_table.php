<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 2): a company's offer on a story (03 §9, P6 = A). Scope C: the company's own row; the
| writer reads it through tenancy X1 and answers it inside setter S10. Deal type, exclusivity and
| window are fixed when it is made; the terms in force are the latest offer, counter or revision
| (kept here for the lists; the thread has every version). One open or accepted offer per company
| and story. `frozen`: paused because the story went under an exclusive option elsewhere
| (`frozen_by_offer_id`, that offer's id) or was unpublished by Prodmee (no offer id);
| `frozen_from` keeps the state it had and `frozen_reason` why (`optioned`, `unpublished` by Prodmee,
| `withdrawn` by the writer), so a republish or a new publish returns the right ones (Clearance Q2). The deal's
| project is in the same company (composite key). Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('story_id')->constrained('stories')->restrictOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deal_type', 16);
            $table->boolean('exclusive');
            $table->smallInteger('term_months');
            $table->jsonb('terms');
            $table->string('status', 20)->default('awaiting_writer');
            $table->string('frozen_from', 20)->nullable();
            $table->string('frozen_reason', 12)->nullable();
            $table->uuid('frozen_by_offer_id')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->uuid('project_id')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'status', 'updated_at']);
            $table->index(['story_id', 'status']);
            $table->foreign(['company_id', 'project_id'], 'offers_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_deal_type_check CHECK (deal_type IN ('option', 'buyout', 'shopping', 'development', 'writing_fee', 'profit_share'))");
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_term_check CHECK (term_months BETWEEN 1 AND 36)');
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_status_check CHECK (status IN ('awaiting_writer', 'awaiting_producer', 'accepted', 'declined', 'withdrawn', 'frozen'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_frozen_check CHECK ((status = 'frozen') = (frozen_from IS NOT NULL) AND (status = 'frozen') = (frozen_reason IS NOT NULL) AND frozen_from IN ('awaiting_writer', 'awaiting_producer'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_frozen_reason_check CHECK (frozen_reason IN ('optioned', 'unpublished', 'withdrawn'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_accepted_check CHECK (status <> 'accepted' OR accepted_at IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX offers_live ON offers (company_id, story_id) WHERE status IN ('awaiting_writer', 'awaiting_producer', 'accepted')");
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
