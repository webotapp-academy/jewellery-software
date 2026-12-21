<?php

namespace App\Modules\Core\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubjectTypeAliasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_audit_entries_store_the_model_alias_not_its_class_name(): void
    {
        $rate = MetalRate::firstOrFail();

        AuditService::log('MetalRates', 'test', 'Alias check', $rate);

        $log = ActivityLog::where('action', 'test')->sole();
        $this->assertSame('metal_rate', $log->subject_type);
        $this->assertTrue($log->subject->is($rate));
    }

    public function test_migration_rewrites_stored_class_names_to_aliases_and_back(): void
    {
        $rate = MetalRate::firstOrFail();
        $requestId = DB::table('approval_requests')->insertGetId([
            'type' => 'rate_change',
            'subject_type' => 'App\Models\MetalRate',
            'subject_id' => $rate->id,
            'requested_by' => auth()->id(),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $logId = DB::table('activity_logs')->insertGetId([
            'module' => 'MetalRates',
            'action' => 'create',
            'subject_type' => 'App\Models\MetalRate',
            'subject_id' => $rate->id,
            'description' => 'Legacy row',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unrelatedId = DB::table('activity_logs')->insertGetId([
            'module' => 'Auth',
            'action' => 'login',
            'subject_type' => null,
            'description' => 'No subject',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = $this->aliasMigration();
        $migration->up();

        $this->assertSame('metal_rate', ApprovalRequest::findOrFail($requestId)->subject_type);
        $this->assertTrue(ApprovalRequest::findOrFail($requestId)->subject->is($rate));
        $this->assertSame('metal_rate', ActivityLog::findOrFail($logId)->subject_type);
        $this->assertNull(ActivityLog::findOrFail($unrelatedId)->subject_type);

        $migration->down();

        $this->assertSame('App\Models\MetalRate', DB::table('approval_requests')->where('id', $requestId)->value('subject_type'));
        $this->assertSame('App\Models\MetalRate', DB::table('activity_logs')->where('id', $logId)->value('subject_type'));
    }

    private function aliasMigration(): Migration
    {
        return require database_path('migrations/2026_12_21_093638_store_model_aliases_in_subject_types.php');
    }
}
