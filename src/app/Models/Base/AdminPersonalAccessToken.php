<?php

/**
 * User Model
 *
 * Represents a common user record with authentication, role management,
 * and update tracking capabilities.
 *
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $login_id
 * @property string $user_name
 * @property string $auth_id
 * @property int|null $insert_user_id
 * @property int|null $update_user_id
 * @property bool $del_flag
 * @property \Carbon\Carbon $updated_at
 * @property-read \App\Models\Base\User|null $updatedBy
 */

namespace App\Models\Base;

use Laravel\Sanctum\PersonalAccessToken;

class AdminPersonalAccessToken extends PersonalAccessToken
{
    protected $connection = 'tenant_common'; // <-- your admin/common connection name

    protected $table = 'personal_access_tokens';
}
