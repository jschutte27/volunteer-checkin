<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('email');
            $table->boolean('notify_signups')->default(true)->after('is_admin');
            $table->foreignId('added_by')->nullable()->after('notify_signups')->constrained('users')->nullOnDelete();
        });

        // Everyone who could sign in before this change was an admin.
        DB::table('users')->update(['is_admin' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn(['is_admin', 'notify_signups']);
        });
    }
};
