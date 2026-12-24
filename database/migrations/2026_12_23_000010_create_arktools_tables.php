<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arktl_jobs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('kind', 16);
            $table->string('status', 12)->index();
            $table->string('step', 12);
            $table->string('note', 32)->nullable();
            $table->unsignedInteger('tick')->default(0);
            $table->longText('data');
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
        });
        Schema::create('arktl_state', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->timestamp('changed_at')->nullable();
            $table->longText('data');
        });
        Schema::create('arktl_clusters', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('owner_id')->index();
            $table->string('cluster_id', 40);
            $table->string('folder', 190)->nullable();
            $table->text('rules');
            $table->timestamps();
        });
        Schema::create('arktl_members', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('cluster')->index();
        });
    }

    public function down(): void
    {
        foreach (['arktl_members', 'arktl_clusters', 'arktl_state', 'arktl_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
