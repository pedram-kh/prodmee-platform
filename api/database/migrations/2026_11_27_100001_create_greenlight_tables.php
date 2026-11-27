<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The greenlight committee (phase 3, P3-plan.md "Data model as it will be built"; 03-DATA-MODEL §8 with
| the differences the plan names). Ten company-owned tables (scope C). Every child row refers to its
| pipeline by (company_id, greenlight_id) and the pipeline to its project by (company_id, project_id),
| so the database refuses a row that points into another company. A committee seat and an approver
| refer to the person's membership by (company_id, user_id) → company_user, so the database refuses a
| person who is not a member. The decision log is append-only (the activity tables' trigger function).
| Structure only: no row is written.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('greenlight_committee_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('user_id');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['company_id', 'user_id']);
            $table->foreign(['company_id', 'user_id'], 'greenlight_committee_members_member_fk')
                ->references(['company_id', 'user_id'])->on('company_user')->cascadeOnDelete();
        });

        Schema::create('greenlights', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('project_id');
            $table->string('stage', 16)->default('submission');
            $table->string('status', 16)->default('open');
            $table->integer('round')->default(1);
            $table->integer('dev_loops')->default(0);
            $table->foreignUuid('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('dropped_at_stage', 16)->nullable();
            $table->timestampsTz();

            $table->unique(['company_id', 'id']);
            $table->unique('project_id');
            $table->index(['company_id', 'status', 'stage']);
            $table->foreign(['company_id', 'project_id'], 'greenlights_project_fk')
                ->references(['company_id', 'id'])->on('projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE greenlights ADD CONSTRAINT greenlights_stage_check CHECK (stage IN ('submission', 'initial', 'gutcheck', 'quadrant', 'ready', 'committee'))");
        DB::statement("ALTER TABLE greenlights ADD CONSTRAINT greenlights_status_check CHECK (status IN ('open', 'greenlit', 'passed'))");
        DB::statement('ALTER TABLE greenlights ADD CONSTRAINT greenlights_round_check CHECK (round >= 1)');
        DB::statement('ALTER TABLE greenlights ADD CONSTRAINT greenlights_dev_loops_check CHECK (dev_loops >= 0)');
        // Passed at a voting stage, named exactly when passed; greenlit only at the committee.
        DB::statement("ALTER TABLE greenlights ADD CONSTRAINT greenlights_dropped_check CHECK ((status = 'passed') = (dropped_at_stage IS NOT NULL) AND (dropped_at_stage IS NULL OR dropped_at_stage IN ('initial', 'gutcheck', 'quadrant', 'committee')) AND (dropped_at_stage IS NULL OR dropped_at_stage = stage))");
        DB::statement("ALTER TABLE greenlights ADD CONSTRAINT greenlights_greenlit_check CHECK (status <> 'greenlit' OR stage = 'committee')");

        Schema::create('greenlight_intake', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id')->unique();
            $table->jsonb('fields')->default('{}');
            $table->jsonb('documents_provided')->default('[]');
            $table->timestampTz('completed_at')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['company_id', 'greenlight_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_intake_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_intake ADD CONSTRAINT greenlight_intake_fields_check CHECK (jsonb_typeof(fields) = 'object')");
        DB::statement("ALTER TABLE greenlight_intake ADD CONSTRAINT greenlight_intake_documents_check CHECK (jsonb_typeof(documents_provided) = 'array')");

        Schema::create('greenlight_approvers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('stage', 16);
            $table->uuid('user_id');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'stage', 'user_id']);
            $table->index(['company_id', 'user_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_approvers_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
            $table->foreign(['company_id', 'user_id'], 'greenlight_approvers_member_fk')
                ->references(['company_id', 'user_id'])->on('company_user')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_approvers ADD CONSTRAINT greenlight_approvers_stage_check CHECK (stage IN ('initial', 'gutcheck'))");

        Schema::create('greenlight_votes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('stage', 16);
            $table->integer('round');
            // Erasure keeps the vote as "Deleted user" (05-SECURITY).
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('value', 8);
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'stage', 'round', 'user_id']);
            $table->index(['company_id', 'greenlight_id', 'stage', 'round']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_votes_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_votes ADD CONSTRAINT greenlight_votes_stage_check CHECK (stage IN ('initial', 'gutcheck', 'quadrant', 'committee'))");
        DB::statement("ALTER TABLE greenlight_votes ADD CONSTRAINT greenlight_votes_value_check CHECK (value IN ('yes', 'no', 'abstain'))");
        DB::statement('ALTER TABLE greenlight_votes ADD CONSTRAINT greenlight_votes_round_check CHECK (round >= 1)');

        Schema::create('greenlight_quadrants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('quadrant', 16);
            $table->string('score', 8)->nullable();
            $table->text('note')->nullable();
            $table->foreignUuid('scored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'quadrant']);
            $table->index(['company_id', 'greenlight_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_quadrants_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_quadrants ADD CONSTRAINT greenlight_quadrants_quadrant_check CHECK (quadrant IN ('creative', 'finance', 'production', 'business'))");
        DB::statement("ALTER TABLE greenlight_quadrants ADD CONSTRAINT greenlight_quadrants_score_check CHECK (score IS NULL OR score IN ('strong', 'ok', 'weak'))");
        DB::statement('ALTER TABLE greenlight_quadrants ADD CONSTRAINT greenlight_quadrants_note_length CHECK (note IS NULL OR char_length(note) <= 5000)');

        Schema::create('greenlight_quadrant_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('quadrant', 16);
            $table->uuid('project_document_id');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'quadrant', 'project_document_id']);
            $table->index(['company_id', 'greenlight_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_quadrant_documents_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
            $table->foreign(['company_id', 'project_document_id'], 'greenlight_quadrant_documents_document_fk')
                ->references(['company_id', 'id'])->on('project_documents')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_quadrant_documents ADD CONSTRAINT greenlight_quadrant_documents_quadrant_check CHECK (quadrant IN ('creative', 'finance', 'production', 'business'))");

        Schema::create('greenlight_checklist', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->smallInteger('item_no');
            $table->string('received', 4)->nullable();
            $table->string('result', 4)->nullable();
            $table->text('note')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['greenlight_id', 'item_no']);
            $table->index(['company_id', 'greenlight_id']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_checklist_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE greenlight_checklist ADD CONSTRAINT greenlight_checklist_item_check CHECK (item_no BETWEEN 1 AND 22)');
        DB::statement("ALTER TABLE greenlight_checklist ADD CONSTRAINT greenlight_checklist_received_check CHECK (received IS NULL OR received IN ('yes', 'no', 'na'))");
        DB::statement("ALTER TABLE greenlight_checklist ADD CONSTRAINT greenlight_checklist_result_check CHECK (result IS NULL OR result IN ('pass', 'flag', 'na'))");
        DB::statement('ALTER TABLE greenlight_checklist ADD CONSTRAINT greenlight_checklist_note_length CHECK (note IS NULL OR char_length(note) <= 2000)');

        Schema::create('greenlight_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestampTz('edited_at')->nullable();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['company_id', 'greenlight_id', 'created_at']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_notes_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE greenlight_notes ADD CONSTRAINT greenlight_notes_body_length CHECK (char_length(body) BETWEEN 1 AND 2000)');

        Schema::create('greenlight_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('greenlight_id');
            $table->string('stage', 16);
            $table->integer('round');
            $table->string('event', 20);
            $table->jsonb('tally')->nullable();
            $table->text('note')->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->index(['company_id', 'greenlight_id', 'created_at']);
            $table->foreign(['company_id', 'greenlight_id'], 'greenlight_events_greenlight_fk')
                ->references(['company_id', 'id'])->on('greenlights')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE greenlight_events ADD CONSTRAINT greenlight_events_stage_check CHECK (stage IN ('submission', 'initial', 'gutcheck', 'quadrant', 'ready', 'committee'))");
        DB::statement("ALTER TABLE greenlight_events ADD CONSTRAINT greenlight_events_event_check CHECK (event IN ('submitted', 'approved', 'rejected', 'sent_to_committee', 'needs_dev', 'greenlit', 'reopened', 'reconsidered'))");
        DB::statement('ALTER TABLE greenlight_events ADD CONSTRAINT greenlight_events_note_length CHECK (note IS NULL OR char_length(note) <= 2000)');
        // Append-only, as the activity tables (the function is theirs, P1-05). A user's erasure sets
        // actor_id to null through the foreign key: that one update is the database's own, so the
        // trigger lets a change through only when nothing but actor_id becomes null.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prodmee_greenlight_events_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.actor_id IS NULL AND OLD.actor_id IS NOT NULL
                    AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'append-only: % on % is refused', TG_OP, TG_TABLE_NAME
                    USING ERRCODE = 'insufficient_privilege';
            END
            $$;
            SQL);
        DB::unprepared('CREATE TRIGGER greenlight_events_no_update_delete BEFORE UPDATE OR DELETE ON greenlight_events FOR EACH ROW EXECUTE FUNCTION prodmee_greenlight_events_guard()');
        DB::unprepared('CREATE TRIGGER greenlight_events_no_truncate BEFORE TRUNCATE ON greenlight_events FOR EACH STATEMENT EXECUTE FUNCTION prodmee_refuse_change()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS greenlight_events_no_update_delete ON greenlight_events');
        DB::unprepared('DROP TRIGGER IF EXISTS greenlight_events_no_truncate ON greenlight_events');
        DB::unprepared('DROP FUNCTION IF EXISTS prodmee_greenlight_events_guard()');
        foreach (['greenlight_events', 'greenlight_notes', 'greenlight_checklist', 'greenlight_quadrant_documents', 'greenlight_quadrants', 'greenlight_votes', 'greenlight_approvers', 'greenlight_intake', 'greenlights', 'greenlight_committee_members'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
