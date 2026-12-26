<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What somebody switched on for a server, and what was seen there last. No row: nothing was switched on, and nothing is ever asked.
        Schema::create('rusttools_desks', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->boolean('figures')->default(false);
            // {on, what, when, time, zone, minutes, text, apart}: restarts when the game or its framework has a new version.
            $table->json('restart')->nullable();
            // {on, time, zone}: plugins from umod.org.
            $table->json('plugins')->nullable();
            // The plans above act with the rights of this person.
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name')->default('');
            $table->json('seen')->nullable();
            // Times are in the zone of the panel and no "timestamp", which some databases change by themselves.
            $table->dateTime('looked_at')->nullable();
            $table->index(['figures', 'looked_at']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        // One strip for each server and day, so that a year of a server is 365 rows and not 100,000.
        Schema::create('rusttools_figures', function (Blueprint $table): void {
            $table->unsignedInteger('server_id');
            $table->date('day');
            $table->mediumText('strip');
            $table->primary(['server_id', 'day']);
            $table->index('day');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
        // Everybody who was seen on a server. No addresses.
        Schema::create('rusttools_people', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->string('steam', 17);
            $table->string('name', 64);
            $table->unsignedInteger('first');
            $table->unsignedInteger('last');
            // Seconds of all visits that are over, and when the one of now began.
            $table->unsignedInteger('played')->default(0);
            $table->unsignedInteger('since')->nullable();
            // Counted by the helper in the game: null without it.
            $table->unsignedInteger('kills')->nullable();
            $table->unsignedInteger('deaths')->nullable();
            $table->unique(['server_id', 'steam']);
            $table->index(['server_id', 'last']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rusttools_people');
        Schema::dropIfExists('rusttools_figures');
        Schema::dropIfExists('rusttools_desks');
    }
};
