<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a branch's daily sales summary goes on Telegram, and when.
 * The bot itself is the platform's (TELEGRAM_BOT_TOKEN); shops add it to their chat.
 *
 * @property \Illuminate\Support\Carbon|null $last_summary_for
 * @property list<string>|null $include the parts that are on; null = all
 */
class TelegramSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'chat_id', 'enabled', 'daily_summary_time', 'include'];

    /** What the daily summary can add to sales, orders and payments (BO-Settings › Telegram). */
    public const array PARTS = ['comparison', 'low_stock', 'variances', 'refunds'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'enabled' => true,
        'daily_summary_time' => '22:00:00',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_summary_for' => 'date',
            'include' => 'array',
        ];
    }

    /** Everything is on until the owner turns a part off. */
    public function includes(string $part): bool
    {
        return $this->include === null || in_array($part, $this->include, true);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
