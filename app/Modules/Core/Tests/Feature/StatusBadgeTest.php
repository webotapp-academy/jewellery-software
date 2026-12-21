<?php

namespace App\Modules\Core\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StatusBadgeTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function statuses(): array
    {
        return [
            'paid is positive' => ['paid', 'bg-emerald-100', 'Paid'],
            'cancelled is negative' => ['cancelled', 'bg-rose-100', 'Cancelled'],
            'partial needs attention' => ['partial', 'bg-amber-100', 'Partial'],
            'underscores read as words' => ['in_progress', 'bg-amber-100', 'In progress'],
            'case is ignored' => ['APPROVED', 'bg-emerald-100', 'Approved'],
            'unknown falls back to neutral' => ['sold', 'bg-slate-100', 'Sold'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_status_maps_to_one_tone(string $status, string $toneClass, string $text): void
    {
        $this->blade('<x-status-badge :status="$status" />', ['status' => $status])
            ->assertSee($toneClass)
            ->assertSeeText($text);
    }
}
