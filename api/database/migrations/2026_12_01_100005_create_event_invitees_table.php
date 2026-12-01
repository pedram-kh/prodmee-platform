<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| An event's invitees (CH-010 T5d): scope C. One of the company's people ((company_id, user_id) →
| company_user, cascade: a person who leaves the company leaves its invitations) on one of its events
| ((company_id, event_id) → events). Who invited them; no accept or decline.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_invitees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('event_id');
            $table->uuid('user_id');
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();

            $table->unique(['event_id', 'user_id']);
            $table->index(['company_id', 'user_id', 'event_id']);
            $table->foreign(['company_id', 'event_id'], 'event_invitees_event_fk')
                ->references(['company_id', 'id'])->on('events')->cascadeOnDelete();
            $table->foreign(['company_id', 'user_id'], 'event_invitees_member_fk')
                ->references(['company_id', 'user_id'])->on('company_user')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_invitees');
    }
};
