<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Videos kept for app store reviews (e.g. Google Play declarations for
 * foreground-service location or full-screen intents): a YouTube link and/or
 * an uploaded file, plus the text used in the declaration.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('app_videos')) {
            return;
        }
        Schema::create('app_videos', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id')->index();
            $table->string('share_code', 16)->unique();   // public watch page: /videos/<share_code>
            $table->string('title');
            $table->string('purpose', 50)->default('other');
            $table->string('youtube_url', 500)->nullable();
            $table->string('file_name')->nullable();   // public/uploads/app_videos/<file_name>
            $table->string('original_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('app_videos');
    }
};
