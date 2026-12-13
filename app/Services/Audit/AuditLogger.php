<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the audit trail for sensitive actions. Always called inside the same
 * transaction as the action, so the log and the change commit together.
 */
final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?Model $actor = null,
        array $data = [],
        ?int $branchId = null,
        ?Staff $approvedBy = null,
    ): AuditLog {
        $log = new AuditLog([
            'action' => $action,
            'branch_id' => $branchId,
            'data' => $data === [] ? null : $data,
            'ip' => request()->ip(),
            'approved_by_staff_id' => $approvedBy?->getKey(),
        ]);

        if ($actor !== null) {
            $log->actor()->associate($actor);
        }

        if ($subject !== null) {
            $log->subject()->associate($subject);
        }

        $log->save();

        return $log;
    }
}
