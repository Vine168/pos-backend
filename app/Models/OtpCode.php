<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time code sent to a phone (platform-wide: sign-up happens before any shop exists).
 *
 * @property OtpPurpose $purpose
 * @property OtpChannel $channel
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $consumed_at
 */
class OtpCode extends Model
{
    protected $fillable = ['phone', 'purpose', 'channel', 'code_hash', 'attempts', 'expires_at', 'consumed_at', 'ip'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'channel' => OtpChannel::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
