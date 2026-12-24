<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_notification_logs', function (Blueprint $table) {
            // Existing reminders retain one slot per account and publication date.
            $table->string('batch_key', 36)->default('daily');
            $table->char('recipient_hash', 64)->nullable();
            $table->json('missing_image_ids')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('attempted_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->index(['status', 'scheduled_at'], 'email_logs_due_idx');
            $table->unique(['user_id', 'notification_type', 'period_date', 'batch_key'], 'email_logs_batch_unique');
        });
        Schema::table('email_notification_logs', function (Blueprint $table) {
            $table->dropUnique('email_logs_user_type_period_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('email_notification_logs')->groupBy('user_id', 'notification_type', 'period_date')
            ->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Archive multiple same-day batches before restoring the old daily limit.');
        }
        Schema::table('email_notification_logs', function (Blueprint $table) {
            $table->unique(['user_id', 'notification_type', 'period_date'], 'email_logs_user_type_period_unique');
        });
        Schema::table('email_notification_logs', function (Blueprint $table) {
            $table->dropUnique('email_logs_batch_unique');
            $table->dropIndex('email_logs_due_idx');
            $table->dropColumn(['batch_key', 'recipient_hash', 'missing_image_ids', 'scheduled_at', 'attempted_at', 'attempts']);
        });
    }
};
