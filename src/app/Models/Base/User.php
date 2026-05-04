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

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Get the database connection for the model.
     * Uses SQLite for testing, PostgreSQL for production.
     */
    public function getConnectionName()
    {
        // Use default connection in testing environment (SQLite)
        if (config('database.default') === 'sqlite') {
            return 'sqlite';
        }

        return 'pgsql';
    }

    /**
     * Get the table associated with the model.
     * Uses simple table name for SQLite, schema-qualified for PostgreSQL.
     */
    public function getTable()
    {
        if (isset($this->table)) {
            return $this->table;
        }

        if (app()->environment('testing') && config('database.default') === 'sqlite') {
            return 'users';
        }

        return 'common.users';
    }

    /**
     * @var array Attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'login_id',
        'user_name',
        'auth_id',
        'insert_user_id',
        'update_user_id',
        'del_flag',
    ];

    /**
     * @var array Attributes hidden from array or JSON conversion.
     */
    protected $hidden = ['password', 'remember_token'];

    /**
     * Automatically hashes the password when it is set.
     *
     * @param  string  $value  The plain text password.
     * @return void
     */
    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }

    /**
     * Format the updated_at timestamp.
     *
     * @param  string  $value  Raw timestamp from the database.
     * @return string Formatted timestamp (Y-m-d H:i:s).
     */
    public function getUpdatedAtAttribute($value)
    {
        return Carbon::parse($value)->format('Y-m-d H:i:s');
    }

    /**
     * Get the user who last updated this user.
     *
     * @return BelongsTo
     */
    public function updatedBy()
    {
        return $this->belongsTo($this::class, 'update_user_id');
    }
}
