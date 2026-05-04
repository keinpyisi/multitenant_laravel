<?php

/**
 * Class Tenant
 *
 * Represents a tenant (client) in the multi-tenant system.
 *
 * @property int $id
 * @property string $client_name
 * @property string $account_name
 * @property string $domain
 * @property string $database
 * @property string $kana
 * @property string|null $logo
 * @property string|null $genre
 * @property string|null $person_in_charge
 * @property string|null $tel
 * @property string|null $address
 * @property string|null $post_code
 * @property string|null $fax_number
 * @property string|null $e_mail
 * @property string|null $homepage
 * @property string|null $support_mail
 * @property string|null $note
 * @property int|null $insert_user_id
 * @property int|null $update_user_id
 * @property bool $del_flag
 * @property string|null $tenent_unique_key
 * @property string|null $theme_color
 * @property int|null $posting_unit_price
 * @property int|null $approval_count
 * @property array|null $maintenance_settings
 * @property-read User|null $creator
 * @property-read User|null $updator
 * @property-read \Illuminate\Database\Eloquent\Collection<User> $tenantUsers
 * @property-read int|null $tenantUsers_count
 *
 * @method static Builder|Tenant activeWith()
 * @method static Builder|Tenant newModelQuery()
 * @method static Builder|Tenant newQuery()
 * @method static Builder|Tenant query()
 */

namespace App\Models\Tenant;

use App\Enums\DISK;
use App\Models\System\BaseModel;
use App\Models\Tenant\Back\User;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class Tenant extends BaseModel
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'tenants';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'client_name',
        'account_name',
        'domain',
        'database',
        'kana',
        'logo',
        'genre',
        'person_in_charge',
        'tel',
        'address',
        'post_code',
        'fax_number',
        'e_mail',
        'homepage',
        'support_mail',
        'note',
        'insert_user_id',
        'update_user_id',
        'del_flag',
        'tenent_unique_key',
        'theme_color',
        'posting_unit_price',
        'approval_count',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'insert_user_id' => 'integer',
        'update_user_id' => 'integer',
        'del_flag' => 'boolean',
    ];

    /**
     * {@inheritDoc}
     * The "booted" method of the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            // API == sanctum
            $model->insert_user_id = Auth::guard('sanctum')->id();
            $model->update_user_id = Auth::guard('sanctum')->id();
        });

        static::updating(function ($model) {
            $model->update_user_id = Auth::guard('sanctum')->id();
        });
    }

    /**
     * Additional attributes to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = ['maintenance_settings']; // Ensure this is added

    /**
     * Get the users associated with the tenant.
     */
    public function tenantUsers(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    /**
     * Get the creator user model.
     *
     * @return BelongsTo
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'insert_user_id', 'id')->where('del_flag', User::STATUS_ACTIVE);
    }

    /**
     * Get the last updater user model.
     *
     * @return BelongsTo
     */
    public function updator()
    {
        return $this->belongsTo(User::class, 'update_user_id', 'id')->where('del_flag', User::STATUS_ACTIVE);
    }

    /**
     * Scope a query to only include active tenants.
     */
    public function scopeActiveWith(Builder $query): Builder
    {
        return $query->where('del_flag', self::STATUS_ACTIVE);
    }

    /**
     * Accessor for the maintenance settings.
     *
     * @return array|null
     */
    public function getMaintenanceSettingsAttribute()
    {
        $tenantSlug = $this->database; // Assuming `slug` is a property in your Tenant model
        $settingPath = $tenantSlug.'/files/_settings/';
        $jsonFileName = 'maintenance.json';
        $fullJsonPath = $settingPath.$jsonFileName;

        // Check if the maintenance.json file exists and read its contents
        if (! Storage::disk(DISK::BACKEND->value)->exists($fullJsonPath)) {
            return null; // Return null if the file doesn't exist
        }

        try {
            $existingJsonContent = Storage::disk(DISK::BACKEND->value)->get($fullJsonPath);
            $config = json_decode($existingJsonContent, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::error('Error decoding existing JSON: '.json_last_error_msg());

                return null;
            }

            return $config; // Return the decoded JSON content
        } catch (Exception $e) {
            Log::error('Error reading existing maintenance settings: '.$e->getMessage());

            return null;
        }
    }
    // If you're using UUID, uncomment the following line
    // use Illuminate\Database\Eloquent\Concerns\HasUuids;
}
