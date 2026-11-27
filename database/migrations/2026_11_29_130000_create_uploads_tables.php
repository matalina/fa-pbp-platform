<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One shared library for every uploaded file: forum posts now, wiki,
        // site and bio pages, avatars and signatures later. MyBB attachments
        // keep their aid as their id, so old [attachment=N] codes still work.
        Schema::create('uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk', 20)->default('public');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('sha256', 64)->index();
            // upload, mybb-attachment, mybb-avatar or remote-image
            $table->string('source', 20)->default('upload');
            // Where an imported file came from, so re-runs reuse it.
            $table->text('source_url')->nullable();
            $table->char('source_hash', 40)->nullable()->unique();
            $table->unsignedInteger('downloads')->default(0);
            $table->timestamps();
        });

        // Files attached to a post (shown under it unless placed inline).
        Schema::create('post_uploads', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('upload_id')->constrained()->cascadeOnDelete();
            $table->primary(['post_id', 'upload_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_uploads');
        Schema::dropIfExists('uploads');
    }
};
