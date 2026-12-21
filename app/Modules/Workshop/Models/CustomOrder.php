<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Crm\Models\Customer;
use Illuminate\Database\Eloquent\Model;

class CustomOrder extends Model
{
    /** @var list<string> */
    public const STATUSES = ['pending_approval', 'approved', 'in_production', 'ready', 'delivered', 'cancelled'];

    /**
     * Allowed next statuses. Orders move forward one step at a time and can be cancelled until they are
     * delivered; delivered and cancelled are final.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        'pending_approval' => ['approved', 'cancelled'],
        'approved' => ['in_production', 'cancelled'],
        'in_production' => ['ready', 'cancelled'],
        'ready' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    /** @var list<string> Statuses where work has started or the piece has been handed over. */
    public const WORK_STARTED = ['in_production', 'ready', 'delivered'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected_delivery' => 'date'];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return list<string>
     */
    public function nextStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    public function isFinal(): bool
    {
        return $this->nextStatuses() === [];
    }

    /**
     * Why this order can't be deleted, or null when it can. An advance is customer money and an order in
     * work has metal and labour against it, so both are cancelled instead of deleted.
     */
    public function deletionBlocker(): ?string
    {
        if ((float) $this->advance_paid > 0) {
            return "Can't delete custom order {$this->order_no}: it has an advance of ".CurrencyFormatter::inr($this->advance_paid).' recorded.'
                .($this->isFinal() ? '' : ' Cancel it instead.');
        }

        if (in_array($this->status, self::WORK_STARTED, true)) {
            return "Can't delete custom order {$this->order_no}: it is ".self::label($this->status).'.'
                .($this->isFinal() ? '' : ' Cancel it instead.');
        }

        if ($this->invoice_id !== null) {
            return "Can't delete custom order {$this->order_no}: it is linked to an invoice.";
        }

        return null;
    }

    public static function label(string $status): string
    {
        return strtolower(str_replace('_', ' ', $status));
    }
}
