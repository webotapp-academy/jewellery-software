<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use Illuminate\Database\Eloquent\Model;

class RepairJob extends Model
{
    /**
     * Repair statuses in order. A job only moves forward (it may skip a step) and is closed once delivered.
     *
     * @var list<string>
     */
    public const STATUSES = ['received', 'in_progress', 'qc', 'ready', 'delivered'];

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

    public function artisan()
    {
        return $this->belongsTo(User::class, 'artisan_id');
    }

    public function isDelivered(): bool
    {
        return $this->status === 'delivered';
    }

    /**
     * @return list<string>
     */
    public function nextStatuses(): array
    {
        $position = array_search($this->status, self::STATUSES, true);

        return $position === false ? [] : array_slice(self::STATUSES, $position + 1);
    }

    /** Charges still to collect, in rupees. */
    public function balanceDue(): float
    {
        return max(0, round((float) $this->repair_charges - (float) $this->paid_amount, 2));
    }

    /**
     * Why this job can't be deleted, or null when it can. Money taken or a piece handed back is history.
     */
    public function deletionBlocker(): ?string
    {
        if ($this->isDelivered()) {
            return "Can't delete repair job {$this->job_no}: it has been delivered.";
        }

        if ((float) $this->paid_amount > 0) {
            return "Can't delete repair job {$this->job_no}: payments have been received against it.";
        }

        return null;
    }

    public static function label(string $status): string
    {
        return strtolower(str_replace('_', ' ', $status));
    }
}
