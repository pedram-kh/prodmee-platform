<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| P4 (content marketplace, run 1): the writer persona (03-DATA-MODEL §9). Scope U: one per user.
| `status` paused hides the writer's stories from Discover (Clearance Q5). Structure only.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('writer_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('pen_name', 80);
            $table->string('representation', 200)->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE writer_profiles ADD CONSTRAINT writer_profiles_status_check CHECK (status IN ('active', 'paused'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('writer_profiles');
    }
};
