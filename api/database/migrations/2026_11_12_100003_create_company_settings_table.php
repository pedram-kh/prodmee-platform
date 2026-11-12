<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Company settings, one row per company (03-DATA-MODEL §3, P1-02). Company-owned.
| ai_model, ai_monthly_token_cap and branding are added by the chunks that use them (P3 = A).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->unique()->constrained('companies')->restrictOnDelete();
            $table->string('default_locale', 5)->default('en');
            $table->char('default_currency', 3)->default('EUR');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE company_settings ADD CONSTRAINT company_settings_locale_check CHECK (default_locale IN ('en', 'es', 'pt', 'fr'))");
        DB::statement("ALTER TABLE company_settings ADD CONSTRAINT company_settings_currency_check CHECK (default_currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
