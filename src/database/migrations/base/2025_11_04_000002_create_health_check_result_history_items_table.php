<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_check_result_history_items', function (Blueprint $table) {
            // Name of the check class or label, e.g. DatabaseCheck, DiskSpaceCheck, etc.
            $table->text('notification_message')->nullable()->after('status');
            $table->uuid('batch')->after('meta')->index();
            $table->timestamp('ended_at')->nullable()->after('batch')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_check_result_history_items');
    }
};
