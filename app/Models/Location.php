<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = ['name', 'code', 'address', 'is_active', 'manager_employee_id', 'is_toll_plaza', 'is_nhai_plaza', 'chainage'];

    /** Receives location transfers by scanning at this location; default plaza custodian. */
    public function manager(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_employee_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_toll_plaza' => 'boolean', 'is_nhai_plaza' => 'boolean'];
    }

    /** Locations the current actor may see (all when unrestricted) — use for pickers and filters. */
    public function scopeVisible(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $ids = \App\Support\CompanyVisibility::locationIds();

        if ($ids !== null) {
            $query->whereIn($this->getTable().'.id', $ids);
        }
    }

    public function users(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }
}
