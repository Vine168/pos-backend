<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\QrCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A printed QR code of the QR menu, for a branch or one of its tables.
 *
 * @property string $code
 */
class QrCode extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<QrCodeFactory> */
    use HasFactory;

    protected $fillable = ['branch_id', 'table_id', 'label', 'active'];

    /** @var array<string, mixed> */
    protected $attributes = ['active' => true];

    protected static function booted(): void
    {
        static::creating(function (QrCode $qr): void {
            $qr->code ??= self::newCode();
        });
    }

    /** 20 lowercase letters/digits: unguessable, short enough for a sticker URL. */
    public static function newCode(): string
    {
        return Str::lower(Str::random(20));
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function url(): string
    {
        return route('qr-menu', ['code' => $this->code]);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id');
    }
}
