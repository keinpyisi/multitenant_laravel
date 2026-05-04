<?php

/**
 * Class FrontUser
 *
 * Represents a front-facing authenticated user in the tenant system.
 *
 * @property int $id
 * @property string $login_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $user_name
 * @property int $tenant_id
 * @property int|null $update_user_id
 * @property string|null $theme_color
 * @property int|null $posting_unit_price
 * @property int|null $approval_count
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Tenant|null $tenant
 *
 * @method static \Illuminate\Database\Eloquent\Builder|FrontUser newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|FrontUser newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|FrontUser query()
 */

namespace App\Models\Tenant\Front;

use App\Models\Tenant\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class FrontUser extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'front_users';

    /**
     * The guard name used for this user.
     *
     * @var string
     */
    protected $guard = 'tenants_front';

    /**
     * {@inheritDoc}
     * Boot method to attach model events.
     */
    public static function boot()
    {
        parent::boot();

        static::updating(function ($user) {
            // Set the update_user_id to the currently authenticated user's ID
            if (isset(auth('tenants_front')->user()->id)) {
                $user->update_user_id = auth('tenants_front')->user()->id;
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'login_id',
        'tenant_id',
        'user_name',
        'update_user_id',
        'theme_color',
        'posting_unit_price',
        'approval_count',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = ['password', 'remember_token'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    /**
     * Get the remember token column name, if it exists.
     *
     * @return string|null
     */
    public function getRememberTokenName()
    {
        return Schema::hasColumn($this->getTable(), 'remember_token') ? 'remember_token' : null;
    }

    /**
     * Mutator: Hash password before saving.
     *
     * @param  string  $value
     */
    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }

    /**
     * Accessor: Format updated_at as Y-m-d H:i:s.
     *
     * @param  string  $value
     * @return string
     */
    public function getUpdatedAtAttribute($value)
    {
        return Carbon::parse($value)->format('Y-m-d H:i:s');
    }

    /**
     * Get the associated tenant.
     */
    public function tenant(): HasOne
    {
        return $this->hasOne(Tenant::class, 'id', 'tenant_id');
    }
}
