<?php

namespace App\Models\Base;

use App\Enums\DISK;
use App\Models\System\BaseModel;
use App\Models\Tenant\User;
use Database\Factories\Base\TenantFactory;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Tenant Model
 *
 * Represents a tenant in the multi-tenant system. Handles metadata, user relationships,
 * dynamic JSON config reading, and status filtering.
 *
 * @property string $client_name
 * @property string $account_name
 * @property string $domain
 * @property string $database
 * @property string $kana
 * @property string $logo
 * @property string $genre
 * @property string $person_in_charge
 * @property string $tel
 * @property string $address
 * @property string $post_code
 * @property string $fax_number
 * @property string $e_mail
 * @property string $homepage
 * @property string $support_mail
 * @property string $note
 * @property int $insert_user_id
 * @property int $update_user_id
 * @property bool $del_flag
 * @property string $tenent_unique_key
 * @property array|null $maintenance_settings
 */
class Tenant extends BaseModel
{
    use HasFactory;

    /**
     * @var string The database connection name.
     */
    protected $connection = null;

    /**
     * Get the database connection for the model.
     *
     * @return string
     */
    public function getConnectionName()
    {
        // Use default connection in testing environment (SQLite)
        if (app()->environment('testing')) {
            return config('database.default');
        }

        // Use pgsql in production/development
        return 'pgsql';
    }

    /**
     * @var string The table name used by the model.
     */
    protected $table = null;

    /**
     * Get the table associated with the model.
     *
     * @return string
     */
    public function getTable()
    {
        if (isset($this->table)) {
            return $this->table;
        }

        // Use simple table name for testing environment
        if (app()->environment('testing')) {
            return 'tenants';
        }

        // Use schema-qualified table name for PostgreSQL
        return 'common.tenants';
    }

    /**
     * @var array Mass assignable attributes.
     */
    protected $fillable = [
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
    ];

    /**
     * @var array Cast rules for model attributes.
     */
    protected $casts = [
        'insert_user_id' => 'integer',
        'update_user_id' => 'integer',
        'del_flag' => 'boolean',
    ];

    /**
     * @var array Additional attributes to be appended when the model is serialized.
     */
    protected $appends = ['maintenance_settings']; // Ensure this is added

    /**
     * {@inheritdoc}
     */
    public static function boot()
    {
        parent::boot();

        static::updating(function ($user) {
            // Set the update_user_id to the currently authenticated user's ID
            if (isset(auth('admin_web')->user()->id)) {
                $user->update_user_id = auth('admin_web')->user()->id;
            }
        });
        static::creating(function ($user) {
            // Set the update_user_id to the currently authenticated user's ID
            if (isset(auth('admin_web')->user()->id)) {
                $user->insert_user_id = auth('admin_web')->user()->id;
            }
        });
    }

    /**
     * Create a new factory instance for the model.
     *
     * @return Factory
     */
    protected static function newFactory()
    {
        return TenantFactory::new();
    }

    /**
     * @var bool Indicates if the model should manage created_at and updated_at.
     */
    public $timestamps = true;

    /**
     * Relationship to the tenant's primary user.
     */
    public function tenent_users(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to filter only active tenants (not soft-deleted).
     */
    public function scopeActiveWith(Builder $query): Builder
    {
        return $query->where('del_flag', $this::STATUS_ACTIVE);
    }

    /**
     * Accessor for tenant's maintenance settings loaded from JSON file.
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
