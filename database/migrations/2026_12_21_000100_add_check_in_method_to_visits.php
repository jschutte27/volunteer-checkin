<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How the visit started: kiosk | self (volunteer's own phone) | admin
        Schema::table('visits', function (Blueprint $table) {
            $table->string('check_in_method', 20)->nullable()->after('kiosk_id');
        });

        DB::table('visits')->whereNotNull('kiosk_id')->update(['check_in_method' => 'kiosk']);
        DB::table('visits')->whereNull('kiosk_id')->update(['check_in_method' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('check_in_method'));
    }
};
