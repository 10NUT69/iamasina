<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dealer_feed_mapping_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('dealer_feed_sources')->cascadeOnDelete();
            $table->char('mapping_key', 64);
            $table->string('state', 20);
            $table->text('brand_code');
            $table->text('model_code');
            $table->string('local_brand')->nullable();
            $table->string('local_model')->nullable();
            $table->string('external_id', 191);
            $table->string('title', 90);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('resolved_at')->nullable();
            $table->unique(['source_id', 'mapping_key'], 'dealer_feed_mapping_source_key_unique');
            $table->index(['resolved_at', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_feed_mapping_notices');
    }
};
