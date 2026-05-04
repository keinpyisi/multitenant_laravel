<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'sso_token_hash')) {
                    $table->string('sso_token_hash', 64)->nullable()->after('password');
                }
                if (!Schema::hasColumn('users', 'sso_token_used_at')) {
                    $table->timestamp('sso_token_used_at')->nullable()->after('sso_token_hash');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['sso_token_hash', 'sso_token_used_at']);
            });
        }
    }
};
