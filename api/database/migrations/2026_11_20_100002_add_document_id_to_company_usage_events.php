<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| P2-06 C-S4 (DC-7 = A): a usage row names the document a transcription read (a company file id of
| the owner company; no key, so a removed document keeps its cost rows). Nullable: every existing row
| stays valid; no existing row is written.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_usage_events', function (Blueprint $table) {
            $table->uuid('document_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_usage_events', function (Blueprint $table) {
            $table->dropColumn('document_id');
        });
    }
};
