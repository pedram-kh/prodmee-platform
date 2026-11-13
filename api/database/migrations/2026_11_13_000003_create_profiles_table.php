<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| A person's shared profile (03-DATA-MODEL §2, P1-04 D2). Scope U: one per user, guarded by
| ProfilePolicy. No row exists until the person saves (or a photo becomes ready).
| visibility: 'connections' is allowed by the column and refused by validation until phase 5 (P7).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('display_name', 120);
            $table->string('headline', 120)->nullable();
            $table->foreignUuid('photo_file_id')->nullable()->constrained('user_files')->nullOnDelete();
            $table->text('bio')->nullable();
            $table->string('availability_note', 160)->nullable();
            $table->jsonb('links')->default('{}');
            $table->string('visibility', 16)->default('private');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE profiles ADD COLUMN languages text[] NOT NULL DEFAULT '{}'");
        DB::statement("ALTER TABLE profiles ADD COLUMN skills text[] NOT NULL DEFAULT '{}'");
        DB::statement("ALTER TABLE profiles ADD CONSTRAINT profiles_visibility_check CHECK (visibility IN ('public', 'connections', 'private'))");
        DB::statement('ALTER TABLE profiles ADD CONSTRAINT profiles_languages_max CHECK (cardinality(languages) <= 6)');
        DB::statement('ALTER TABLE profiles ADD CONSTRAINT profiles_skills_max CHECK (cardinality(skills) <= 20)');
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
