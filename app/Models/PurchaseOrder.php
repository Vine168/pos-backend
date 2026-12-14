<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An order to a supplier for one branch (BO-PO). Draft → sent → received
 * (stock goes in) or cancelled.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $supplier_id
 * @property int $number
 * @property PurchaseOrderStatus $status
 * @property \Illuminate\Support\Carbon|null $expected_on
 * @property int $total_usd_cents
 * @property string|null $note
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $received_at
 * @property int|null $received_by
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read Supplier $supplier
 * @property-read Branch $branch
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PurchaseOrderLine> $lines
 * @property-read User|null $creator
 */
class PurchaseOrder extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'supplier_id', 'expected_on', 'note'];

    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'number' => 'integer',
            'expected_on' => 'date',
            'total_usd_cents' => 'integer',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** "PO-0032" */
    public function reference(): string
    {
        return sprintf('PO-%04d', $this->number);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('sort')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
