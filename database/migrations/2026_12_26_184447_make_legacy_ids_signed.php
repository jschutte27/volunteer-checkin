<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The legacy check-in log's IDs are negative (its identity counter started below zero). */
    private const TABLES = ['ministries', 'volunteers', 'screening_questions', 'visits'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->integer('legacy_id')->nullable()->change());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedInteger('legacy_id')->nullable()->change());
        }
    }
};
