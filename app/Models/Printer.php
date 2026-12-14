<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PrinterConnection;
use App\Enums\PrinterRole;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A receipt or kitchen printer at a branch. Devices read the list from the bootstrap.
 *
 * @property PrinterConnection $connection
 * @property PrinterRole $prints
 */
class Printer extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'name', 'connection', 'address', 'paper_width', 'prints', 'auto_print', 'active'];

    protected function casts(): array
    {
        return [
            'connection' => PrinterConnection::class,
            'prints' => PrinterRole::class,
            'paper_width' => 'integer',
            'auto_print' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
