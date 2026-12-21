<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the filters and sorts on the dashboard, staff and Approvals & Audit pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->index('status');
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('login_histories', function (Blueprint $table) {
            $table->index('logged_in_at');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex(['date']);
        });

        Schema::table('login_histories', function (Blueprint $table) {
            $table->dropIndex(['logged_in_at']);
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('approval_requests', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });
    }
};
