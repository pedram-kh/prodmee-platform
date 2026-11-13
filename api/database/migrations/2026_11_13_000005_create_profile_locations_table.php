<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Where a person is based, up to 3: an ISO 3166-1 alpha-2 country and a city (03-DATA-MODEL §2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('profiles')->restrictOnDelete();
            $table->char('country', 2);
            $table->string('city', 80)->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['profile_id', 'position']);
        });

        DB::statement("ALTER TABLE profile_locations ADD CONSTRAINT profile_locations_country_check CHECK (country ~ '^[A-Z]{2}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_locations');
    }
};
