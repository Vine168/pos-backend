<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Models\Device;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Creates a one-time pairing code for a device (shown once in /office).
 * Only the sha256 of the code is stored; a new code replaces the old one.
 */
final readonly class GeneratePairingCode
{
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I

    public function __construct(private AuditLogger $audit) {}

    /**
     * @return string the code formatted for display, e.g. "K7PQ-M3XA"
     */
    public function handle(Device $device): string
    {
        $raw = '';
        for ($i = 0; $i < 8; $i++) {
            $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        // Reload first: a stale copy could make the write look like a no-op.
        $device->refresh()->forceFill([
            'pairing_code_hash' => self::hash($raw),
            'pairing_code_expires_at' => Date::now()->addMinutes((int) config('pos.pairing_code_ttl_minutes')),
        ])->save();

        $this->audit->log('device.pairing_code_created', $device, auth()->user() instanceof Model ? auth()->user() : null, branchId: $device->branch_id);

        return substr($raw, 0, 4).'-'.substr($raw, 4);
    }

    public static function hash(string $code): string
    {
        $normalized = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return hash('sha256', $normalized);
    }
}
