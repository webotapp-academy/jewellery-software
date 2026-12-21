<?php

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\Customer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The birthday and anniversary panel on the CRM page. Two queries per event type (the next 30 days
 * and the current month) feed both the list and every window count, instead of a full customer
 * scan per window.
 */
class UpcomingEventsBoard
{
    /** @var array<string, string> Window key => stats key shown on the filter buttons. */
    public const WINDOWS = [
        'today' => 'today',
        '7days' => 'seven_days',
        '15days' => 'fifteen_days',
        '30days' => 'one_month',
        'this_month' => 'this_month',
    ];

    /** @var list<string> */
    public const EVENT_TYPES = ['all', 'birthday', 'anniversary'];

    /** @var array<string, array{icon: string, event_name: string, field: string}> */
    private const TYPES = [
        'birthday' => ['icon' => '🎂', 'event_name' => 'Birthday', 'field' => 'dob'],
        'anniversary' => ['icon' => '💍', 'event_name' => 'Anniversary', 'field' => 'anniversary'],
    ];

    /**
     * @return array{events: Collection<int, array{customer: Customer, type: string, icon: string, event_name: string, date: mixed, next_date: mixed, days_until: int, badge: string}>, stats: array<string, int>}
     */
    public function build(string $window, string $eventType): array
    {
        $stats = array_fill_keys(array_values(self::WINDOWS), 0);
        $events = collect();

        foreach (self::TYPES as $type => $meta) {
            $nextThirtyDays = $this->entries(Customer::getUpcomingEvents($type, '30days'), $type, $meta);
            $thisMonth = $this->entries(Customer::getUpcomingEvents($type, 'this_month'), $type, $meta);

            $stats['today'] += $nextThirtyDays->where('days_until', 0)->count();
            $stats['seven_days'] += $nextThirtyDays->where('days_until', '<=', 7)->count();
            $stats['fifteen_days'] += $nextThirtyDays->where('days_until', '<=', 15)->count();
            $stats['one_month'] += $nextThirtyDays->count();
            $stats['this_month'] += $thisMonth->count();

            if ($eventType !== 'all' && $eventType !== $type) {
                continue;
            }

            $events = $events->concat($window === 'this_month'
                ? $thisMonth
                : $nextThirtyDays->where('days_until', '<=', Customer::EVENT_WINDOW_DAYS[$window]));
        }

        return ['events' => $events->sortBy('days_until')->values(), 'stats' => $stats];
    }

    /**
     * @param  EloquentCollection<int, Customer>  $customers
     * @param  array{icon: string, event_name: string, field: string}  $meta
     * @return Collection<int, array{customer: Customer, type: string, icon: string, event_name: string, date: mixed, next_date: mixed, days_until: int, badge: string}>
     */
    private function entries(EloquentCollection $customers, string $type, array $meta): Collection
    {
        return $customers->toBase()->map(function (Customer $customer) use ($type, $meta): array {
            $days = (int) $customer->daysUntilEvent($type);

            return [
                'customer' => $customer,
                'type' => $type,
                'icon' => $meta['icon'],
                'event_name' => $meta['event_name'],
                'date' => $customer->{$meta['field']},
                'next_date' => $customer->nextEventDate($type),
                'days_until' => $days,
                'badge' => match ($days) {
                    0 => 'Today!',
                    1 => 'Tomorrow (1 day)',
                    default => "In {$days} days",
                },
            ];
        });
    }
}
