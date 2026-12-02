<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class KitAssignment extends Model
{
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        // Company isolation — visible when any member movement is (see AssetMovement).
        static::addGlobalScope('company_visibility', function (\Illuminate\Database\Eloquent\Builder $builder) {
            if (! \App\Support\CompanyVisibility::isRestricted()) {
                return;
            }

            $ids = \App\Support\CompanyVisibility::ids();
            $locationIds = \App\Support\CompanyVisibility::locationIds();

            $builder->where(fn ($q) => $q->whereHas('movements')->orWhere(function ($t) use ($ids, $locationIds) {
                if ($ids !== null) {
                    $t->whereIn('to_company_id', $ids);
                }
                if ($locationIds !== null) {
                    $t->whereIn('to_location_id', $locationIds);
                }
            }));
        });
    }

    protected $fillable = [
        'kit_id', 'direction', 'parent_assignment_id',
        'movement_type_id', 'to_company_id', 'to_custodian_id', 'to_location_id', 'to_department_id',
        'approval_mode', 'status', 'approval_request_id', 'requested_by',
    ];

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function movementType(): BelongsTo
    {
        return $this->belongsTo(MovementType::class);
    }

    public function toCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'to_company_id');
    }

    public function toCustodian(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_custodian_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Single-mode grouping: the batch whose kit_assignment_id points back here. */
    public function batch(): HasOne
    {
        return $this->hasOne(AssetMovementBatch::class, 'kit_assignment_id');
    }

    /** All movements for this assignment (single or per_asset), via the denormalized column. */
    public function movements(): HasMany
    {
        return $this->hasMany(AssetMovement::class, 'kit_assignment_id');
    }

    /**
     * Ad-hoc bundles still out with these assets: completed "out" assignments without a kit
     * template that have no completed return. Keyed by asset id (template kits are shown from
     * kit_assets instead). One query for a whole page of assets.
     *
     * @param  array<int>  $assetIds
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function heldBundlesFor(array $assetIds): \Illuminate\Support\Collection
    {
        if ($assetIds === []) {
            return collect();
        }

        $bundles = self::query()
            ->whereNull('kit_id')->where('direction', 'out')->where('status', 'completed')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('kit_assignments as r')
                ->whereColumn('r.parent_assignment_id', 'kit_assignments.id')->where('r.status', 'completed'))
            ->whereHas('movements', fn ($q) => $q->whereIn('asset_id', $assetIds))
            ->with(['movements' => fn ($q) => $q->whereIn('asset_id', $assetIds)->select('id', 'asset_id', 'kit_assignment_id')])
            ->latest('id')->get();

        $byAsset = collect();
        foreach ($bundles as $bundle) {
            foreach ($bundle->movements as $movement) {
                $byAsset->put($movement->asset_id, $byAsset->get($movement->asset_id, $bundle));
            }
        }

        return $byAsset;
    }

    /** Consumed by ApprovalRequest::getApprovableLabelAttribute() for the approver inbox. */
    public function getApprovalLabel(): string
    {
        $label = $this->kit?->name ?? 'Ad-hoc bundle';

        return ($this->direction === 'return' ? 'Kit return' : 'Kit assignment') . ' — ' . $label;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('kit');
    }
}
