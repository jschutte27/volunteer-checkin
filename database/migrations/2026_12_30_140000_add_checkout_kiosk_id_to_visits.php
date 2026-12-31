<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The kiosk used to check out (kiosk_id is the one used to check in). */
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->foreignId('checkout_kiosk_id')->nullable()->after('kiosk_id')
            ->constrained('kiosks')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropConstrainedForeignId('checkout_kiosk_id'));
    }
};
