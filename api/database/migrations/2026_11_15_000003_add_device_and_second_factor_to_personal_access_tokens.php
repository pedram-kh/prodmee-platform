<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A sign-in token describes its device and records a passed second factor (P1-07, D5, D6; P1 = A,
| P8 = A). Nullable columns only; no row is written.
| - device_label: browser and system family ("Firefox on macOS"), never the raw User-Agent;
| - country_code: two letters, only from a trusted edge header (empty locally); no IP address;
| - second_factor_at: when this token last passed the second factor (12 hours, P2; step-up 15
|   minutes, P3).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('device_label', 64)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->timestamp('second_factor_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['device_label', 'country_code', 'second_factor_at']);
        });
    }
};
