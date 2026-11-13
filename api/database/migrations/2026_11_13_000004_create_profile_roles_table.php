<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* A profile's roles, up to 5; the first (position 0) is the main one (03-DATA-MODEL §2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('profiles')->restrictOnDelete();
            $table->string('label', 60);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['profile_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_roles');
    }
};
