<?php

use App\Models\Tenant\Back\User;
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
        //
        Schema::create('batch_log', function (Blueprint $table) {
            $table->id('log_id')->comment('ログID');
            $table->integer('data_id')->nullable()->comment('対象ログID');
            $table->string('log_type')->nullable()->comment('ログ種類')->index();
            $table->string('message')->nullable()->comment('ログ内容');
            $table->string('target_table')->nullable()->comment('ログ対象テーブル');
            $table->foreignIdFor(User::class)->comment('作成ユーザーID');
            $table->boolean('mark_flag')->default(false)->nullable()->comment('マークフラグ');
            $table->boolean('del_flag')->default(false)->comment('削除フラグ');
            $table->timestamps();
        });
        DB::statement("COMMENT ON TABLE batch_log IS 'マスタ_ログ管理'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
