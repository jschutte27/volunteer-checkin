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
            // Set when the volunteer signed themselves up on a kiosk.
            $table->timestamp('signed_up_at')->nullable()->after('comment');
            // Null while a self sign-up waits for an admin's approval.
            $table->timestamp('approved_at')->nullable()->after('signed_up_at');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });

        // Everyone who already exists was added by staff: treat as approved.
        DB::table('volunteers')->update(['approved_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('volunteers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['signed_up_at', 'approved_at']);
        });
    }
};
