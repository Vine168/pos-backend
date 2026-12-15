<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;

/**
 * An offline change a device sent (POST /sync) that the server refused, for
 * support to see (Admin-Client, Admin-Support). Kept 30 days.
 *
 * @property int $id
 * @property int|null $device_id
 * @property string $op
 * @property string|null $ref
 * @property string $code
 * @property string $message
 * @property \Illuminate\Support\Carbon $created_at
 */
class SyncError extends Model
{
    use BelongsToTenant;
    use MassPrunable;

    public const int KEEP_DAYS = 30;

    public const null UPDATED_AT = null;

    protected $fillable = ['device_id', 'op', 'ref', 'code', 'message'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScopes()->where('created_at', '<', Date::now()->subDays(self::KEEP_DAYS));
    }
}
