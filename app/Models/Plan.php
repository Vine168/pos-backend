<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\Module;
use App\Models\Concerns\HasTranslations;
use Carbon\CarbonImmutable;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A SaaS plan (platform-owned, no tenant_id): price per interval, included
 * modules and limits (null = unlimited).
 *
 * @property array<string, string> $name
 * @property BillingInterval $interval
 * @property list<string> $modules
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = ['code', 'name', 'price_usd_cents', 'interval', 'modules', 'max_branches', 'max_devices', 'trial_days', 'active', 'sort'];

    /** @var array<string, mixed> */
    protected $attributes = ['modules' => '["core"]', 'interval' => 'month', 'trial_days' => 0, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'modules' => 'array',
            'interval' => BillingInterval::class,
            'price_usd_cents' => 'integer',
            'max_branches' => 'integer',
            'max_devices' => 'integer',
            'trial_days' => 'integer',
            'active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return list<string> modules a shop on this plan gets (core always) */
    public function moduleValues(): array
    {
        return array_values(array_unique([Module::Core->value, ...array_intersect($this->modules, Module::values())]));
    }

    /** End (exclusive) of a billing period starting on $start. */
    public function periodEnd(CarbonImmutable $start): CarbonImmutable
    {
        return $this->interval === BillingInterval::Year ? $start->addYearNoOverflow() : $start->addMonthNoOverflow();
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
