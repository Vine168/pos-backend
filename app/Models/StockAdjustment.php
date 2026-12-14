<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockAdjustmentReason;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One saved adjustment (BO-Stock-Adjust): a reason, a note and the movements
 * it made. Value is signed: stock added (+) or written off (−).
 *
 * @property int $id
 * @property int $branch_id
 * @property StockAdjustmentReason $reason
 * @property int|null $to_branch_id
 * @property string|null $note
 * @property int $value_usd_cents
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, StockItemMovement> $movements
 * @property-read User|null $user
 * @property-read Branch|null $toBranch
 */
class StockAdjustment extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['branch_id', 'reason', 'to_branch_id', 'note', 'value_usd_cents', 'user_id'];

    protected function casts(): array
    {
        return ['reason' => StockAdjustmentReason::class, 'value_usd_cents' => 'integer'];
    }

    /** @return HasMany<StockItemMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockItemMovement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }
}
