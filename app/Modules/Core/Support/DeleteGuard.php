<?php

namespace App\Modules\Core\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Refuses to delete a record that other records still depend on, with a message the user can act on.
 * Foreign keys in this app cascade, so a plain delete would erase invoices, bills or savings history.
 *
 *     DeleteGuard::ensureUnused($supplier, $supplier->name, [
 *         'purchaseInvoices' => 'purchase bill(s)',
 *         'payments' => 'payment(s)',
 *     ]);
 *
 * Throws a ValidationException (key "delete"), which the layout shows in its error summary.
 */
class DeleteGuard
{
    /**
     * @param  array<string, string>  $relations  relation name => plural label
     *
     * @throws ValidationException
     */
    public static function ensureUnused(Model $model, string $label, array $relations): void
    {
        $inUse = [];

        foreach ($relations as $relation => $noun) {
            $count = $model->{$relation}()->count();

            if ($count > 0) {
                $inUse[] = "{$count} {$noun}";
            }
        }

        if ($inUse !== []) {
            self::refuse("Can't delete {$label}: it still has ".self::listing($inUse).'.');
        }
    }

    /**
     * @throws ValidationException
     */
    public static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['delete' => $message]);
    }

    /**
     * @param  list<string>  $parts
     */
    private static function listing(array $parts): string
    {
        if (count($parts) === 1) {
            return $parts[0];
        }

        return implode(', ', array_slice($parts, 0, -1)).' and '.end($parts);
    }
}
