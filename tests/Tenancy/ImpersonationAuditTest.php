<?php

namespace Tests\Tenancy;

use App\Enums\ImpersonationEndReason;
use App\Models\ImpersonationLog;
use LogicException;

class ImpersonationAuditTest extends TenantTestCase
{
    public function test_an_open_log_can_be_ended_once_and_nothing_else_can_change(): void
    {
        $log = $this->openLog();

        $log->target_email = 'changed@acme.test';

        try {
            $log->save();
            $this->fail('A snapshot column was changed.');
        } catch (LogicException) {
            $log->refresh();
            $this->assertSame('ada@acme.test', $log->target_email);
        }

        $log->ended_at = '2026-11-29 13:00:00';
        $log->ended_reason = ImpersonationEndReason::Stopped;
        $log->save();

        $log->ended_at = '2026-11-29 14:00:00';

        try {
            $log->save();
            $this->fail('ended_at was changed a second time.');
        } catch (LogicException) {
            $log->refresh();
            $this->assertSame('2026-11-29 13:00:00', $log->ended_at->format('Y-m-d H:i:s'));
            $this->assertSame(ImpersonationEndReason::Stopped, $log->ended_reason);
        }

        try {
            $log->delete();
            $this->fail('An impersonation log was deleted.');
        } catch (LogicException) {
            $this->assertNotNull(ImpersonationLog::query()->find($log->id));
        }
    }

    private function openLog(): ImpersonationLog
    {
        return ImpersonationLog::query()->create([
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'context' => 'central',
            'impersonator_type' => 'central_admin',
            'impersonator_id' => 4,
            'impersonator_name' => 'Sam Support',
            'impersonator_email' => 'sam@platform.test',
            'target_user_id' => '9',
            'target_name' => 'Ada',
            'target_email' => 'ada@acme.test',
            'target_role' => 'admin',
            'started_at' => '2026-11-29 12:00:00',
            'ip_address' => '203.0.113.44',
            'user_agent' => 'AuditBrowser/2.0',
        ]);
    }
}
