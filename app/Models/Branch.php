<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Time\OpeningHours;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array<string, array{open: string, close: string}|null>|null $opening_hours
 */
class Branch extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'name', 'address', 'province', 'phone', 'business_day_cutoff', 'opening_hours', 'timezone', 'receipt_header', 'receipt_footer', 'active', 'qr_ordering',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'opening_hours' => 'array', 'qr_ordering' => 'boolean'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<Printer, $this> */
    public function printers(): HasMany
    {
        return $this->hasMany(Printer::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** @return HasMany<BranchProduct, $this> */
    public function productSettings(): HasMany
    {
        return $this->hasMany(BranchProduct::class);
    }

    public function effectiveTimezone(): string
    {
        return $this->timezone ?? $this->tenant->timezone;
    }

    public function hours(): OpeningHours
    {
        return new OpeningHours($this->opening_hours);
    }

    /** Short label for tight spots, e.g. "Toul Kork" → "TK", "BKK1" stays "BKK1" (BO-Products). */
    public function shortName(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) <= 1) {
            return mb_strtoupper(mb_substr($this->name, 0, 5));
        }

        return mb_strtoupper(implode('', array_map(fn (string $w): string => mb_substr($w, 0, 1), array_slice($words, 0, 4))));
    }
}
