<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('dealer_url_locality_id')->nullable()->constrained('localities')->restrictOnDelete();
        });

        Schema::create('dealer_url_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_url_aliases');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dealer_url_locality_id');
        });
    }
};
