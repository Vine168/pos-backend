<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only tenant-owned model, used to prove BelongsToTenant isolation
 * before the real tenant tables exist.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 */
class TenantItem extends Model
{
    use BelongsToTenant;

    protected $table = 'test_tenant_items';

    protected $fillable = ['tenant_id', 'name'];

    public static function createTable(): void
    {
        Schema::create('test_tenant_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('name');
            $table->timestamps();
        });
    }
}
