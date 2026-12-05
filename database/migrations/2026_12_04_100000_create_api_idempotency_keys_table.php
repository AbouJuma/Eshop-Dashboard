<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The mobile app works offline and sends its saved changes when the phone is back online.
 * Each change carries an Idempotency-Key, so a change sent twice (lost reply, retry) is done once.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('api_idempotency_keys')) {
            return;
        }
        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->char('key_hash', 64)->unique();   // sha256 of user + key
            $table->string('method', 10);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status')->nullable(); // null while the first request is running
            $table->longText('body')->nullable();
            $table->string('content_type', 100)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
