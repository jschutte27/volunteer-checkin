<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marks the "Deleted volunteer" record that keeps deleted volunteers' check-ins. */
    public function up(): void
    {
        Schema::table('volunteers', fn (Blueprint $table) => $table->boolean('placeholder')->default(false)->after('active'));
    }

    public function down(): void
    {
        Schema::table('volunteers', fn (Blueprint $table) => $table->dropColumn('placeholder'));
    }
};
