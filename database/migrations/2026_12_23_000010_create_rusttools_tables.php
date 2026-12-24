<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rusttools_plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            // The plan acts with the rights of this person.
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name');
            $table->boolean('on');
            $table->string('kind', 10);
            $table->json('rule');
            $table->json('wants');
            // Which seed of the list comes next.
            $table->unsignedInteger('turn');
            $table->string('note', 40)->nullable();
            // Times are in the zone of the panel and no "timestamp", which some databases change by themselves.
            $table->dateTime('next_at')->nullable();
            $table->timestamps();
            $table->index(['on', 'next_at']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('rusttools_wipes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name');
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->string('kind', 10);
            $table->string('status', 10);
            $table->string('step', 10);
            $table->json('steps');
            $table->unsignedInteger('tick');
            $table->json('wants');
            $table->json('data');
            $table->string('note', 40)->nullable();
            $table->boolean('kept');
            $table->boolean('cancel');
            $table->dateTime('due_at');
            $table->timestamps();
            $table->dateTime('finished_at')->nullable();
            $table->index(['server_id', 'status']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rusttools_wipes');
        Schema::dropIfExists('rusttools_plans');
    }
};
