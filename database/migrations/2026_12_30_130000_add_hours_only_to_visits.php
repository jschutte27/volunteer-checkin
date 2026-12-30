<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A check-in entered as a number of hours, without real times: it's stored from
     * midnight on that day for that long, and shown as "hours only".
     */
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->boolean('hours_only')->default(false)->after('duration_minutes'));
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('hours_only'));
    }
};
