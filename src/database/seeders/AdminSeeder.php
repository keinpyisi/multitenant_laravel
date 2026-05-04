<?php

namespace Database\Seeders;

use App\Http\Traits\DBTraits;
use App\Models\Base\User;
use Exception;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdminSeeder extends Seeder
{
    use DBTraits;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        try {
            //       ここに記述しているのはデフォルト値で、.envから読み込むようになっているから、
            // .env　の
            // ADMIN_PASSWORD=Eu3JQpJ44AGN
            // ADMIN_USERNAME=developer
            // を変更してください。

            $data = [
                [
                    'login_id' => env('ADMIN_USERNAME', 'developer'),
                    'user_name' => env('ADMIN_USERNAME', 'developer'),
                    'name' => env('ADMIN_USERNAME', 'developer'),
                    'password' => env('ADMIN_PASSWORD', 'Eu3JQpJ44AGN'),
                ],
            ];
            $this->changeDB('common');
            DB::beginTransaction();
            foreach ($data as $record) {
                User::create($record);
            }
            DB::commit();
        } catch (Exception $ex) {
            log_message('Error occurred during admin seeding: ', [
                'exception' => $ex->getMessage(),
            ]);
            DB::rollBack();
        } finally {
            // Always reset search path back to common in case of failure
            $this->changeDB('common');
        }
    }
}
