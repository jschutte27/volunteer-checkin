<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ministry areas a volunteer can serve in (legacy: ministry table).
        Schema::create('ministries', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('category')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        // Legacy: CHKIN_Users_Names (volunteers, not admin logins).
        Schema::create('volunteers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('badge_code')->nullable()->unique();
            $table->string('email')->nullable();
            $table->string('cell_phone')->nullable();
            $table->string('home_phone')->nullable();
            $table->foreignId('default_ministry_id')->nullable()->constrained('ministries')->nullOnDelete();
            $table->foreignId('last_ministry_id')->nullable()->constrained('ministries')->nullOnDelete();
            $table->timestamp('last_checked_in_at')->nullable();
            $table->boolean('active')->default(true);
            $table->text('comment')->nullable();
            $table->unsignedInteger('legacy_id')->nullable()->index();
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
        });

        // Legacy: CHKIN_Signin_Questions.
        Schema::create('screening_questions', function (Blueprint $table) {
            $table->id();
            $table->string('question', 500);
            // The answer that lets the volunteer check in (true = Yes).
            $table->boolean('expected_answer')->default(false);
            // Shown and spoken when the answer differs from the expected one.
            $table->string('failure_message', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        // Paired kiosk devices. Only a SHA-256 hash of the device token is stored.
        Schema::create('kiosks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('token_hash', 64)->nullable()->unique();
            $table->foreignId('paired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // Short-lived QR pairing requests created by an unpaired kiosk.
        Schema::create('kiosk_pairings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 8);
            $table->string('secret_hash', 64);
            $table->string('requested_ip', 45)->nullable();
            $table->string('requested_user_agent', 500)->nullable();
            $table->foreignId('kiosk_id')->nullable()->constrained('kiosks')->cascadeOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Legacy: CHKIN_CheckIN_Log.
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volunteer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ministry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('kiosk_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('checked_in_at')->index();
            $table->timestamp('checked_out_at')->nullable()->index();
            // kiosk | admin | auto | screening
            $table->string('checkout_method', 20)->nullable();
            $table->boolean('passed_screening')->default(true);
            $table->text('comment')->nullable();
            $table->unsignedInteger('legacy_id')->nullable()->index();
            $table->timestamps();

            $table->index(['volunteer_id', 'checked_out_at']);
        });

        // Legacy: ChkIN_SignIn_QuestionsLog. Question text and expected answer are
        // copied so history stays accurate after a question is edited.
        Schema::create('visit_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('screening_question_id')->nullable()->constrained()->nullOnDelete();
            $table->string('question', 500);
            $table->boolean('answer');
            $table->boolean('expected_answer');
            $table->timestamps();
        });

        // Legacy: AutoCheckOutLog.
        Schema::create('auto_checkout_runs', function (Blueprint $table) {
            $table->id();
            $table->string('triggered_by', 50);
            $table->unsignedInteger('closed_count')->default(0);
            $table->timestamps();
        });

        // Kiosk welcome-screen announcement (legacy: RTF file).
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('body');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['announcements', 'auto_checkout_runs', 'visit_answers', 'visits', 'kiosk_pairings', 'kiosks', 'screening_questions', 'volunteers', 'ministries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
