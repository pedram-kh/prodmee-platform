<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A company's own provider key (P1-06, D10; Q4: platform key by default, own key optional). Scope
| C. The key is encrypted with APP_KEY and never returned; last4 is what the UI shows.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_api_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('provider', 32);
            $table->text('key_encrypted');
            $table->string('last4', 4);
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestamps();

            $table->unique(['company_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_api_keys');
    }
};
