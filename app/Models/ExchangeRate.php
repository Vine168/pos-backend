<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Money\ExchangeRate as Rate;
use Database\Factories\ExchangeRateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;

/**
 * A tenant's USD→KHR rate from `effective_from` on. Rows are never edited:
 * a new rate is a new row, so history stays intact. Orders snapshot the rate.
 *
 * @property \Illuminate\Support\Carbon $effective_from
 */
class ExchangeRate extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ExchangeRateFactory> */
    use HasFactory;

    protected $fillable = ['usd_to_khr', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return [
            'usd_to_khr' => 'integer',
            'effective_from' => 'datetime',
        ];
    }

    /**
     * The rate in effect now for the tenant in context (or null if none is set yet).
     */
    public static function current(): ?self
    {
        return static::query()
            ->where('effective_from', '<=', Date::now())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  Builder<ExchangeRate>  $query
     */
    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function toRate(): Rate
    {
        return Rate::of($this->usd_to_khr);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
