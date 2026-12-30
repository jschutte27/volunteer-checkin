<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the volunteer last changed this check-in themselves on /me (null: never). */
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->timestamp('volunteer_edited_at')->nullable()->after('checkout_method'));
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('volunteer_edited_at'));
    }
};
