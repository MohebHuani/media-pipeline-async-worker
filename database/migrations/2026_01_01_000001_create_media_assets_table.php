<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('original_path', 255);
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('original_bytes');
            $table->unsignedBigInteger('webp_bytes')->nullable();
            $table->string('webp_status', 32)->default('pending')->index();
            $table->json('variants')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
