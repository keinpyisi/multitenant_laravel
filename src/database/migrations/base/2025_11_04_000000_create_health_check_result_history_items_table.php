<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_check_result_history_items', function (Blueprint $table) {
            $table->id();

            // Name of the check class or label, e.g. DatabaseCheck, DiskSpaceCheck, etc.
            $table->string('check_name');

            // Status string: "ok", "warning", "failed", "crashed", etc.
            $table->string('status')->nullable();

            // Optional short summary (Spatie stores summary here)
            $table->text('short_summary')->nullable();

            // Detailed JSON with meta fields (may include elapsed_ms, etc.)
            $table->json('meta')->nullable();

            // Laravel timestamps
            $table->timestamps();

            // Indexes for faster queries
            $table->index('check_name');
            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_check_result_history_items');
    }
};
