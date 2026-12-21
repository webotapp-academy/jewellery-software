<?php

namespace App\Modules\Finance\Support;

use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Finance\Models\FinancialAccount;
use App\Modules\Finance\Models\Voucher;
use Illuminate\Validation\ValidationException;

/**
 * What a voucher does to account balances, shared by posting and deleting so a delete reverses
 * exactly what the post applied.
 *
 * - receipt: +amount on the account
 * - payment: -amount on the account
 * - contra:  -amount on the account, +amount on the contra account
 * - journal: no balance change (a record only)
 */
class VoucherLedger
{
    /**
     * Balance change per account id for a voucher of this shape.
     *
     * @return array<int, float>
     */
    public static function movements(string $type, int $accountId, ?int $contraAccountId, float $amount): array
    {
        return match ($type) {
            'receipt' => [$accountId => $amount],
            'payment' => [$accountId => -$amount],
            'contra' => [$accountId => -$amount, (int) $contraAccountId => $amount],
            default => [],
        };
    }

    /**
     * Locks the affected accounts (in id order, so two vouchers on the same pair can't deadlock),
     * refuses any change that would leave a balance below zero, then applies the changes.
     * Must run inside a transaction.
     *
     * @param  array<int, float>  $movements  account id => balance change
     * @param  callable(FinancialAccount, float): string  $describeShortfall  message for an account that would go negative
     *
     * @throws ValidationException
     */
    public static function apply(array $movements, string $errorKey, callable $describeShortfall): void
    {
        if ($movements === []) {
            return;
        }

        $accounts = FinancialAccount::whereKey(array_keys($movements))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($movements as $accountId => $change) {
            $account = $accounts->get($accountId);

            if ($account === null) {
                throw ValidationException::withMessages([$errorKey => 'One of the voucher\'s accounts no longer exists.']);
            }

            if ($change < 0 && round((float) $account->balance + $change, 2) < 0) {
                throw ValidationException::withMessages([$errorKey => $describeShortfall($account, $change)]);
            }
        }

        foreach ($movements as $accountId => $change) {
            $accounts->get($accountId)->increment('balance', $change);
        }
    }

    /**
     * The voucher's own balance changes, negated.
     *
     * @return array<int, float>
     */
    public static function reversalOf(Voucher $voucher): array
    {
        return array_map(
            fn (float $change): float => -$change,
            self::movements($voucher->type, (int) $voucher->account_id, $voucher->contra_account_id === null ? null : (int) $voucher->contra_account_id, (float) $voucher->amount),
        );
    }

    public static function formatBalance(FinancialAccount $account): string
    {
        return CurrencyFormatter::inr($account->balance, 2);
    }
}
