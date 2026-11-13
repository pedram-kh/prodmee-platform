<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| A company's logo (03-DATA-MODEL §3, P1-04 D6). Nullable; set only when a logo upload is ready.
| Additive: no existing row is written.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->foreignUuid('logo_file_id')->nullable()->constrained('company_files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('logo_file_id');
        });
    }
};
