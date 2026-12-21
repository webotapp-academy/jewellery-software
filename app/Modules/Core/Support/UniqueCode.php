<?php

namespace App\Modules\Core\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates a record whose human code (INV-2026-0007, JW-00042...) is derived from the table, retrying
 * when another request took the same code first. Replaces bare max(id)+1, which 500s on a collision.
 *
 *     $item = UniqueCode::create(fn (int $attempt) => InventoryItem::create([
 *         'item_code' => 'JW-'.str_pad(InventoryItem::max('id') + 1 + $attempt, 5, '0', STR_PAD_LEFT),
 *         ...
 *     ]));
 *
 * $attempt starts at 0, so the callback can step past a code that is taken but not yet counted
 * (a gap, or a row inserted between the read and the write). Each try runs in a savepoint so a
 * failed insert does not abort an outer transaction.
 */
class UniqueCode
{
    /**
     * @template TModel
     *
     * @param  callable(int): TModel  $create
     * @return TModel
     */
    public static function create(callable $create, int $attempts = 5): mixed
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction(fn () => $create($attempt));
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt + 1 >= $attempts) {
                    throw $exception;
                }
            }
        }
    }
}
