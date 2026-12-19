<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Small key/value settings (branding etc.). The logo is stored here too,
        // so containers stay stateless and need no shared file storage.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // Stored on check-out so reports can SUM hours in plain SQL.
        Schema::table('visits', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')->nullable()->after('checked_out_at');
        });

        DB::table('visits')->whereNotNull('checked_out_at')->orderBy('id')->each(function ($visit) {
            DB::table('visits')->where('id', $visit->id)->update([
                'duration_minutes' => max(0, intdiv(strtotime($visit->checked_out_at) - strtotime($visit->checked_in_at), 60)),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('duration_minutes'));
        Schema::dropIfExists('settings');
    }
};
