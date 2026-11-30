<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The people in a group (CH-008, G1–G2): scope C. The membership is referenced inside its company
| (company_id, user_id → company_user): leaving the company deletes the membership and, with it, the
| person's group rows. Only owners, admins and members are put in a group (G2, checked in the
| action); a role change to external removes the person's rows in the same transaction, and the one
| helper also joins the membership (active, internal role), so nothing reaches through a group from
| the moment a person is disabled or becomes external (C2). Index (company_id, user_id) leads with the
| company (C3).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->uuid('group_id');
            $table->uuid('user_id');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['group_id', 'user_id']);
            $table->index(['company_id', 'user_id', 'group_id']);
            $table->foreign(['company_id', 'group_id'], 'group_members_group_fk')
                ->references(['company_id', 'id'])->on('groups')->restrictOnDelete();
            $table->foreign(['company_id', 'user_id'], 'group_members_membership_fk')
                ->references(['company_id', 'user_id'])->on('company_user')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_members');
    }
};
