<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Groups (CH-008, G1): scope C. A company's owners and admins name groups (Mexico, Spain, Service)
| and put people in them. Removing a group soft-deletes it (P1 = A): its rows stay and give nothing
| (C1), as the one helper reads live groups only. (company_id, id) is unique so the child tables refer
| to a group inside its company. A name is unique per company among live groups, case-insensitive.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('name', 80);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'id']);
        });
        DB::statement('create unique index groups_company_name_live_unique on groups (company_id, lower(name)) where deleted_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('groups');
    }
};
