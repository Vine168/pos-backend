<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Who the shop buys stock from (BO-PO, BO-Inventory "Suppliers").
 *
 * @property int $id
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $telegram
 * @property string|null $payment_terms
 * @property int|null $lead_time_days
 * @property string|null $notes
 * @property bool $active
 */
class Supplier extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = ['name', 'contact_name', 'phone', 'telegram', 'payment_terms', 'lead_time_days', 'notes', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'lead_time_days' => 'integer'];
    }

    /** @return HasMany<StockItem, $this> */
    public function stockItems(): HasMany
    {
        return $this->hasMany(StockItem::class);
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
