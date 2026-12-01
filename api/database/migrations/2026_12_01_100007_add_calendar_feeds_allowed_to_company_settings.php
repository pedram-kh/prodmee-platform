<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| CH-010 P8 = A: a company may turn calendar subscribe links off (Settings → Company, owners and
| admins). On by default (a column default; no row is written). While off, every link of the company
| answers "not available" and none can be made; on again, the existing links work again.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->boolean('calendar_feeds_allowed')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('calendar_feeds_allowed');
        });
    }
};
