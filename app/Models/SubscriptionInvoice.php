<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The platform's invoice to a shop for one billing period.
 *
 * @property SubscriptionInvoiceStatus $status
 * @property array<string, string> $plan_name
 * @property list<array{kind: string, module: string|null, name: array<string, string>, amount_usd_cents: int}>|null $lines plan, then add-ons (null before add-ons existed)
 * @property \Illuminate\Support\Carbon $period_start
 * @property \Illuminate\Support\Carbon $period_end
 * @property \Illuminate\Support\Carbon $issued_on
 * @property \Illuminate\Support\Carbon $due_on
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property \Illuminate\Support\Carbon|null $reminded_at
 */
class SubscriptionInvoice extends Model
{
    use BelongsToTenant;
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['plan_name'];

    protected $guarded = ['tenant_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionInvoiceStatus::class,
            'plan_name' => 'array',
            'amount_usd_cents' => 'integer',
            'period_start' => 'date',
            'period_end' => 'date',
            'issued_on' => 'date',
            'due_on' => 'date',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'reminded_at' => 'datetime',
            'reminders_sent' => 'integer',
            'lines' => 'array',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function markedPaidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_paid_by');
    }

    /** "Growth + QR menu ordering": the plan and the add-ons billed. */
    public function summary(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $name = fn (array $n): string => $n[$locale] ?? $n['en'] ?? '';

        return collect($this->lines ?? [['name' => $this->plan_name]])->map(fn (array $line): string => $name($line['name']))->filter()->join(' + ');
    }
}
