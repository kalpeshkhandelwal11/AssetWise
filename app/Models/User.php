<?php

namespace App\Models;

use App\Support\NotificationCatalog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, LogsActivity;

    protected $fillable = [
        'name',
        'email',
        'password',
        'mfa_enabled',
        'must_change_password',
        'password_changed_at',
        'is_active',
        'last_login_at',
        'department_id',
        'branch_id',
        'designation_id',
        'all_companies',
        'all_locations',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'password'             => 'hashed',
            'mfa_enabled'          => 'boolean',
            'must_change_password' => 'boolean',
            'is_active'            => 'boolean',
            'all_companies'        => 'boolean',
            'all_locations'        => 'boolean',
            'password_changed_at'  => 'datetime',
            'last_login_at'        => 'datetime',
        ];
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    public function exportLogs(): HasMany
    {
        return $this->hasMany(ExportLog::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /** The employee record for this user, when they are also a person who can hold assets. */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Assets this user holds *as an employee* — custodianship now lives on the linked
     * employee (users -> employees.user_id -> assets.custodian_id). Empty when the user
     * has no employee record.
     */
    public function custodiedAssets(): HasManyThrough
    {
        return $this->hasManyThrough(Asset::class, Employee::class, 'user_id', 'custodian_id', 'id', 'id');
    }

    /** Companies whose data this user may see (ignored when all_companies / companies.view_all). */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }

    /** @var int[]|null|false false = not yet computed this request */
    private array|null|false $visibleCompanyIdsCache = false;

    /**
     * Company ids this user may see, or null when unrestricted. Cached on the instance —
     * call forgetVisibleCompanies() after changing assignments mid-request.
     *
     * @return int[]|null
     */
    public function visibleCompanyIds(): ?array
    {
        if ($this->visibleCompanyIdsCache !== false) {
            return $this->visibleCompanyIdsCache;
        }

        if ($this->all_companies || $this->can('companies.view_all')) {
            return $this->visibleCompanyIdsCache = null;
        }

        return $this->visibleCompanyIdsCache = $this->companies()->pluck('companies.id')
            ->map(fn ($id) => (int) $id)->all();
    }

    public function canSeeCompany(?int $companyId): bool
    {
        $ids = $this->visibleCompanyIds();

        return $ids === null || ($companyId !== null && in_array($companyId, $ids, true));
    }

    public function forgetVisibleCompanies(): void
    {
        $this->visibleCompanyIdsCache = false;
        $this->visibleLocationIdsCache = false;
    }

    /** Toll plazas / sites whose assets this user may see (ignored when all_locations). */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withTimestamps();
    }

    /** @var int[]|null|false false = not yet computed this request */
    private array|null|false $visibleLocationIdsCache = false;

    /**
     * Location ids this user may see, or null when unrestricted. Layered on top of company
     * access: a restricted user must pass both. Cached like visibleCompanyIds().
     *
     * @return int[]|null
     */
    public function visibleLocationIds(): ?array
    {
        if ($this->visibleLocationIdsCache !== false) {
            return $this->visibleLocationIdsCache;
        }

        if ($this->all_locations ?? true) {
            return $this->visibleLocationIdsCache = null;
        }

        return $this->visibleLocationIdsCache = $this->locations()->pluck('locations.id')
            ->map(fn ($id) => (int) $id)->all();
    }

    public function createdAssets(): HasMany
    {
        return $this->hasMany(Asset::class, 'created_by');
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    /**
     * Reads the LOADED relation when present (NotificationService::sendMany() eager-loads
     * it once per batch to avoid a query per recipient) and falls back to a fresh query
     * only when called standalone. Missing row = inherits the catalog default.
     */
    public function wantsEmailFor(string $type): bool
    {
        $preferences = $this->relationLoaded('notificationPreferences')
            ? $this->notificationPreferences
            : $this->notificationPreferences()->where('type', $type)->get();

        $preference = $preferences->firstWhere('type', $type);

        if ($preference) {
            return $preference->email_enabled;
        }

        return in_array('mail', app(NotificationCatalog::class)->channels($type), true);
    }

    // Convenience: highest session_lifetime_minutes across all roles (null = global default)
    public function sessionLifetimeMinutes(): ?int
    {
        $max = $this->roles->max('session_lifetime_minutes');
        return $max ?? null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name', 'email', 'is_active', 'mfa_enabled', 'must_change_password',
                'department_id', 'branch_id', 'designation_id',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('user');
    }
}
