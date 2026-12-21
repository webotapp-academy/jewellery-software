<?php

namespace App\Modules\Admin\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Which invoices count as sales in reports: not cancelled, not returned (the customer was refunded and the
 * pieces are back in stock) and not estimates (an estimate sells nothing).
 */
class CountedSales
{
    /** Old-gold receipts that were approved (including those since melted or sent to the refinery). */
    public const OLD_GOLD_ACCEPTED_STATUSES = ['approved', 'melted', 'refinery_transferred'];

    /**
     * @template TQuery of Builder
     *
     * @param  TQuery  $query  a query on invoices, or one joined to it
     * @return TQuery
     */
    public static function apply(Builder $query, string $table = 'invoices'): Builder
    {
        return $query
            ->whereNotIn("{$table}.status", ['cancelled', 'returned', 'estimate'])
            ->where("{$table}.invoice_type", '!=', 'estimate');
    }
}
