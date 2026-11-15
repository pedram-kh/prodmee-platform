<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A company's partner code (P2-02 half 2, D7, P5 = A, P7 = A): scope C, one per company. Found by
| `code_hmac` (the code is a credential: never stored in clear); `code_encrypted` lets the company's
| owners and admins see it again. Rotating replaces both; the old code stops working.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_partner_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->unique()->constrained('companies');
            $table->string('code_hmac', 64)->unique();
            $table->text('code_encrypted');
            $table->foreignUuid('rotated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_partner_codes');
    }
};
