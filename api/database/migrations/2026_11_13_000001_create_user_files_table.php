<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Files owned by a person (P1-04, P1 = A; 03-DATA-MODEL §4 split into user_files and company_files so
| that no table has an optional company_id). Scope U: owned by user_id, guarded by policies.
| As built: no owner_type/owner_id, name, label, checksum, visibility, is_current or version yet
| (a photo is attached by profiles.photo_file_id); purged_at records that prune removed the objects.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('collection', 32);
            $table->string('status', 16)->default('pending');
            $table->string('rejection_reason', 32)->nullable();
            $table->string('declared_type', 32);
            $table->unsignedBigInteger('declared_bytes');
            $table->string('s3_key', 200)->unique();
            $table->string('mime_type', 32)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->jsonb('meta')->default('{}');
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'collection']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE user_files ADD CONSTRAINT user_files_status_check CHECK (status IN ('pending', 'processing', 'ready', 'rejected'))");
        DB::statement("ALTER TABLE user_files ADD CONSTRAINT user_files_collection_check CHECK (collection IN ('profile_photo'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('user_files');
    }
};
