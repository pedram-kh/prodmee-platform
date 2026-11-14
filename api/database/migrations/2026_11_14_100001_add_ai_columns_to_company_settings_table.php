<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sícala settings per company (P1-06, D9, D10; P2 = B, P4 = A). Both nullable: null means the
| platform default from config/prodmee/sicala.php. The cap is a cost in USD micros (Q6), not tokens
| (inventory premise 3). Structure only: no row is written.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('ai_model', 64)->nullable();
            $table->bigInteger('ai_monthly_cap_micros')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['ai_model', 'ai_monthly_cap_micros']);
        });
    }
};
