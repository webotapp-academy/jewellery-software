<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;

class ManufacturingOrder extends Model
{
    /**
     * Karigar job stages in production order. A job only moves forward (it may skip a stage, e.g. no
     * stone setting on a plain band) and stops at completed.
     *
     * @var list<string>
     */
    public const STAGES = ['metal_issued', 'stone_setting', 'polishing', 'finishing', 'qc', 'completed'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected_date' => 'date', 'completed_date' => 'date'];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function artisan()
    {
        return $this->belongsTo(User::class, 'artisan_id');
    }

    public function isCompleted(): bool
    {
        return $this->stage === 'completed';
    }

    /**
     * Stages this job may move to next.
     *
     * @return list<string>
     */
    public function nextStages(): array
    {
        $position = array_search($this->stage, self::STAGES, true);

        return $position === false ? [] : array_slice(self::STAGES, $position + 1);
    }

    /**
     * Why this job can't be deleted, or null when it can. Once work starts past metal issue the job
     * is the only record of where the issued metal went.
     */
    public function deletionBlocker(): ?string
    {
        if ($this->stage !== 'metal_issued') {
            return "Can't delete manufacturing job {$this->job_no}: it has moved past metal issue (now ".self::label($this->stage).') and holds the issued-metal record.';
        }

        return null;
    }

    public static function label(string $stage): string
    {
        return strtolower(str_replace('_', ' ', $stage));
    }
}
