<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single-row table with the gym's contact details shown on the Info tab.
 * Every field starts empty; an admin fills them in from the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_info', function (Blueprint $table): void {
            $table->id();
            $table->string('address', 255)->nullable();
            $table->string('maps_url', 500)->nullable();
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_info');
    }
};
