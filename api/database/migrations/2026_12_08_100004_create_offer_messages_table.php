<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (run 2): the deal's thread (P6, P9): every offer, counter, revision and answer, timestamped,
| kept as the record of what was offered and accepted. Scope C, the offer's company. `side` says who
| spoke; `author_id` the person (null once their account is gone). `freeze` and `resume` are
| Prodmee's notes when the offer is paused and returned (Clearance Q2). No plain messages (phase 5).
| Terms: at most 10 {label, value} pairs (checked by the API). Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('offer_id');
            $table->string('side', 10);
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 10);
            $table->jsonb('terms')->nullable();
            $table->text('note')->nullable();
            $table->string('reason', 16)->nullable();
            $table->timestampTz('created_at');

            $table->index(['company_id', 'offer_id', 'created_at']);
            $table->foreign(['company_id', 'offer_id'], 'offer_messages_offer_fk')
                ->references(['company_id', 'id'])->on('offers')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE offer_messages ADD CONSTRAINT offer_messages_side_check CHECK (side IN ('producer', 'writer', 'prodmee'))");
        DB::statement("ALTER TABLE offer_messages ADD CONSTRAINT offer_messages_kind_check CHECK (kind IN ('offer', 'counter', 'revised', 'accept', 'decline', 'withdraw', 'freeze', 'resume'))");
        DB::statement("ALTER TABLE offer_messages ADD CONSTRAINT offer_messages_reason_check CHECK (reason IN ('optioned', 'unpublished', 'withdrawn'))");
        DB::statement('ALTER TABLE offer_messages ADD CONSTRAINT offer_messages_note_length CHECK (char_length(note) <= 2000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_messages');
    }
};
