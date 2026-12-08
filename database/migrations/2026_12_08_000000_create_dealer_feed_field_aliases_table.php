<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dealer_feed_field_aliases', function (Blueprint $table) {
            $table->string('alias_key', 191)->primary();
            $table->string('field', 32);
            $table->string('source_column', 255);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_feed_field_aliases');
    }
};
