<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Google avatar URLs can run well past 255 characters. */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->text('avatar_url')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('avatar_url', 2048)->nullable()->change());
    }
};
