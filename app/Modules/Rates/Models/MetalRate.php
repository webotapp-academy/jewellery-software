<?php

namespace App\Modules\Rates\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetalRate extends Model
{
    /** Request attribute that memoises latestRate() lookups for the current HTTP request. */
    private const LATEST_RATE_CACHE = 'metal_rates.latest';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetLatestRates());
        static::deleted(fn () => self::forgetLatestRates());
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Purities auto-calculated from this 24K rate when it was published. */
    public function derivedRates(): HasMany
    {
        return $this->hasMany(self::class, 'derived_from_id');
    }

    /**
     * The approved rate in effect now: the branch's own rate when it has one, otherwise the global
     * (all-branch) rate, otherwise 0. Memoised per HTTP request, because the layout, POS and the
     * dashboard ask for the same metal and purity many times while rendering one page.
     */
    public static function latestRate(string $metalType, string $purity, ?int $branchId = null): float
    {
        $attributes = request()->attributes;
        $cache = $attributes->get(self::LATEST_RATE_CACHE, []);
        $key = $metalType.'|'.$purity.'|'.($branchId ?? '');

        if (! array_key_exists($key, $cache)) {
            $cache[$key] = self::findLatestRate($metalType, $purity, $branchId);
            $attributes->set(self::LATEST_RATE_CACHE, $cache);
        }

        return $cache[$key];
    }

    /** Drops memoised latestRate() values, so a rate written in this request is seen straight away. */
    public static function forgetLatestRates(): void
    {
        request()->attributes->remove(self::LATEST_RATE_CACHE);
    }

    private static function findLatestRate(string $metalType, string $purity, ?int $branchId): float
    {
        $query = self::query()
            ->where('metal_type', $metalType)
            ->where('purity', $purity)
            ->where('status', 'approved')
            ->where('effective_at', '<=', now());

        if ($branchId) {
            $query->where(fn ($scope) => $scope->where('branch_id', $branchId)->orWhereNull('branch_id'))
                ->orderByRaw('branch_id is null');
        } else {
            $query->whereNull('branch_id');
        }

        $rate = $query->orderByDesc('effective_at')->orderByDesc('id')->value('rate_per_gram');

        return $rate === null ? 0.0 : (float) $rate;
    }
}
