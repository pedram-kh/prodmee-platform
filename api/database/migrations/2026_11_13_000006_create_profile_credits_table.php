<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A person's credits (03-DATA-MODEL §2). Entered by hand in P1-04: source is always 'manual' and
| verified always false (D2; 'imdb' stays unused until an import exists).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_credits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('profiles')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('role', 80);
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('source', 16)->default('manual');
            $table->boolean('verified')->default(false);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['profile_id', 'position']);
        });

        DB::statement("ALTER TABLE profile_credits ADD CONSTRAINT profile_credits_source_check CHECK (source IN ('manual', 'imdb'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_credits');
    }
};
