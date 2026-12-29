<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('volunteers', function (Blueprint $table) {
            // Off unless an admin allows it for that volunteer.
            $table->boolean('remote_login')->default(false)->after('email');
            $table->string('emergency_contact_name')->nullable()->after('home_phone');
            $table->string('emergency_contact_phone', 50)->nullable()->after('emergency_contact_name');
        });

        // Don't lock out anyone currently signed in on their own device.
        DB::table('volunteers')
            ->whereIn(DB::raw('lower(email)'), DB::table('volunteer_devices')->where('expires_at', '>', now())->select(DB::raw('lower(email)')))
            ->update(['remote_login' => true]);
    }

    public function down(): void
    {
        Schema::table('volunteers', function (Blueprint $table) {
            $table->dropColumn(['remote_login', 'emergency_contact_name', 'emergency_contact_phone']);
        });
    }
};
