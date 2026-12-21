<?php

namespace App\Modules\Crm\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Workshop\Models\CustomOrder;
use App\Modules\Workshop\Models\RepairJob;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $guarded = ['id'];

    /**
     * Rolling windows for birthday/anniversary lists: window key (and its aliases) => days ahead.
     *
     * @var array<string, int>
     */
    public const EVENT_WINDOW_DAYS = [
        'today' => 0, '1day' => 0, '1' => 0,
        '7days' => 7, '7' => 7,
        '15days' => 15, '15' => 15,
        '30days' => 30, '1month' => 30, '30' => 30,
    ];

    /** @var list<string> Window keys meaning "the current calendar month". */
    public const EVENT_MONTH_WINDOWS = ['month', 'this_month'];

    protected function casts(): array
    {
        return ['dob' => 'date', 'anniversary' => 'date'];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function oldGoldPurchases(): HasMany
    {
        return $this->hasMany(OldGoldPurchase::class);
    }

    public function goldSchemes(): HasMany
    {
        return $this->hasMany(GoldScheme::class);
    }

    public function customOrders(): HasMany
    {
        return $this->hasMany(CustomOrder::class);
    }

    public function repairJobs(): HasMany
    {
        return $this->hasMany(RepairJob::class);
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(CustomerWishlist::class);
    }

    public function daysUntilEvent(string $type = 'birthday'): ?int
    {
        $thisYearEvent = $this->nextEventDate($type);

        if (! $thisYearEvent) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($thisYearEvent, false);
    }

    /**
     * Next occurrence of the birthday or anniversary, today included. A 29 February date falls on
     * 1 March in years that are not leap years.
     */
    public function nextEventDate(string $type = 'birthday'): ?Carbon
    {
        $date = $this->{self::eventField($type)};

        if (! $date) {
            return null;
        }

        $now = now()->startOfDay();
        $thisYearEvent = Carbon::create($now->year, $date->month, $date->day)->startOfDay();

        if ($thisYearEvent->lt($now)) {
            $thisYearEvent = Carbon::create($now->year + 1, $date->month, $date->day)->startOfDay();
        }

        return $thisYearEvent;
    }

    /**
     * Customers whose birthday or anniversary falls in the window, soonest first.
     *
     * Windows: today/1day/1, 7days/7, 15days/15, 30days/1month/30 (rolling, today included) and
     * month/this_month (current calendar month). Any other window returns everyone with that date.
     *
     * @return Collection<int, Customer>
     */
    public static function getUpcomingEvents(string $type = 'birthday', string $window = '7days'): Collection
    {
        return static::upcomingEventsQuery($type, $window)
            ->get()
            ->sortBy(fn (Customer $customer): ?int => $customer->daysUntilEvent($type))
            ->values();
    }

    /**
     * The SQL side of getUpcomingEvents: filters on month and day so only matching rows are loaded.
     * Uses whereMonth/whereDay, which Laravel compiles for both SQLite and MySQL.
     *
     * @return Builder<Customer>
     */
    public static function upcomingEventsQuery(string $type = 'birthday', string $window = '7days'): Builder
    {
        $field = self::eventField($type);
        $query = static::query()->whereNotNull($field);

        if (in_array($window, self::EVENT_MONTH_WINDOWS, true)) {
            return $query->whereMonth($field, now()->month);
        }

        if (! array_key_exists($window, self::EVENT_WINDOW_DAYS)) {
            return $query;
        }

        $dayRanges = self::monthDayRanges(self::EVENT_WINDOW_DAYS[$window]);

        return $query->where(function (Builder $outer) use ($field, $dayRanges): void {
            foreach ($dayRanges as $month => [$firstDay, $lastDay]) {
                $outer->orWhere(function (Builder $inner) use ($field, $month, $firstDay, $lastDay): void {
                    $inner->whereMonth($field, $month)
                        ->whereDay($field, '>=', $firstDay)
                        ->whereDay($field, '<=', $lastDay);
                });
            }
        });
    }

    private static function eventField(string $type): string
    {
        return $type === 'anniversary' ? 'anniversary' : 'dob';
    }

    /**
     * Calendar days from today to today + $daysAhead, grouped by month as [first day, last day].
     * In a year without 29 February, 1 March also covers stored 29 February dates.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    private static function monthDayRanges(int $daysAhead): array
    {
        $ranges = [];
        $day = now()->startOfDay();

        for ($offset = 0; $offset <= $daysAhead; $offset++) {
            $dates = [[$day->month, $day->day]];

            if ($day->month === 3 && $day->day === 1 && ! $day->isLeapYear()) {
                $dates[] = [2, 29];
            }

            foreach ($dates as [$month, $dayOfMonth]) {
                $ranges[$month] = [
                    min($ranges[$month][0] ?? $dayOfMonth, $dayOfMonth),
                    max($ranges[$month][1] ?? $dayOfMonth, $dayOfMonth),
                ];
            }

            $day = $day->copy()->addDay();
        }

        return $ranges;
    }
}
