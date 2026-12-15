<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Actions\Admin\ReplyToTicket;
use App\Actions\Billing\ChangePlan;
use App\Enums\SupportTicketStatus;
use App\Models\Device;
use App\Models\Plan;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Admin\ClientHealth;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Url;
use RuntimeException;

/**
 * Admin-Support: the inbox of support tickets from the back office, one open
 * on the right with the client's devices and the tools to settle it.
 */
class Support extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'support';

    protected string $view = 'admin.support';

    #[Url]
    public ?int $ticket = null;

    #[Url]
    public ?int $client = null;

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.support');
    }

    public static function getNavigationBadge(): ?string
    {
        $open = SupportTicket::query()->where('status', SupportTicketStatus::Open)->count();

        return $open > 0 ? (string) $open : null;
    }

    public function getTitle(): string
    {
        return __('admin.support.title');
    }

    public function getSubheading(): ?string
    {
        return __('admin.support.subheading');
    }

    /** @return Collection<int, SupportTicket> */
    public function tickets(): Collection
    {
        return SupportTicket::query()
            ->with('tenant.subscription.plan')
            ->when($this->client !== null, fn ($q) => $q->where('tenant_id', $this->client))
            ->orderByRaw("case status when 'open' then 0 when 'waiting' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();
    }

    public function current(): ?SupportTicket
    {
        $id = $this->ticket ?? $this->tickets()->first()?->id;

        return $id === null ? null : SupportTicket::query()->with(['tenant.subscription.plan', 'user'])->find($id);
    }

    public function open(int $id): void
    {
        $this->ticket = $id;
    }

    /** @return Collection<int, Device> */
    public function devices(SupportTicket $ticket): Collection
    {
        return app(TenantContext::class)->run($ticket->tenant_id, fn () => Device::query()->with(['branch:id,name', 'latestSyncError'])
            ->whereNull('revoked_at')->whereNotNull('paired_at')->orderBy('last_seen_at')->get());
    }

    /** @return array{key: string, label: string, color: string} */
    public function health(SupportTicket $ticket): array
    {
        return (new ClientHealth([$ticket->tenant]))->health($ticket->tenant);
    }

    public function setStatus(string $status): void
    {
        $ticket = $this->current();
        $status = SupportTicketStatus::tryFrom($status);
        if ($ticket === null || $status === null) {
            return;
        }

        $ticket->update(['status' => $status, 'solved_at' => $status === SupportTicketStatus::Solved ? Date::now() : null]);
        $this->audit($ticket, 'support.'.$status->value);
    }

    public function noteAction(): Action
    {
        return Action::make('note')
            ->label(__('admin.support.add_note'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->schema([Textarea::make('note')->label(__('admin.support.note'))->required()->maxLength(2000)->rows(4)])
            ->action(function (array $data): void {
                $ticket = $this->current();
                if ($ticket === null) {
                    return;
                }
                $user = auth()->user();
                $notes = $ticket->meta['notes'] ?? [];
                $notes[] = ['by' => $user instanceof User ? $user->name : '—', 'at' => Date::now()->toIso8601String(), 'text' => (string) $data['note']];
                $ticket->update(['meta' => [...($ticket->meta ?? []), 'notes' => $notes]]);
                $this->audit($ticket, 'support.note');
            });
    }

    /** Answer the client on their Telegram chats; the ticket then waits for them. */
    public function replyAction(): Action
    {
        return Action::make('reply')
            ->label(__('admin.support.reply'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->disabled(fn (): bool => ($ticket = $this->current()) === null || app(ReplyToTicket::class)->chats($ticket) === [])
            ->tooltip(fn (): ?string => ($ticket = $this->current()) !== null && app(ReplyToTicket::class)->chats($ticket) === [] ? __('admin.support.reply_no_chat') : null)
            ->modalDescription(__('admin.support.reply_help'))
            ->modalSubmitActionLabel(__('admin.support.reply_send'))
            ->schema([Textarea::make('text')->label(__('admin.support.reply_text'))->required()->maxLength(3000)->rows(5)])
            ->action(function (array $data, ReplyToTicket $reply): void {
                $ticket = $this->current();
                $user = auth()->user();
                if ($ticket === null || ! $user instanceof User) {
                    return;
                }

                try {
                    $reply->handle($ticket, $user, (string) $data['text']);
                    Notification::make()->success()->title(__('admin.support.reply_sent'))->send();
                } catch (RuntimeException) {
                    Notification::make()->danger()->title(__('admin.support.reply_failed'))->send();
                }
            });
    }

    /** A plan change the owner asked for: done here, and the ticket is solved. */
    public function applyPlanAction(): Action
    {
        return Action::make('applyPlan')
            ->label(fn (): string => __('admin.support.apply_plan', ['plan' => $this->requestedPlan()?->translate('name') ?? '—']))
            ->icon(Heroicon::OutlinedArrowsUpDown)
            ->requiresConfirmation()
            ->modalDescription(__('office.tenants.change_plan_help'))
            ->visible(fn (): bool => $this->requestedPlan() !== null && $this->current()?->tenant->subscription !== null && $this->current()->status !== SupportTicketStatus::Solved)
            ->action(function (): void {
                $ticket = $this->current();
                $plan = $this->requestedPlan();
                $subscription = $ticket?->tenant->subscription;
                if ($ticket === null || $plan === null || $subscription === null) {
                    return;
                }

                app(ChangePlan::class)->handle($subscription, $plan);
                $ticket->update(['status' => SupportTicketStatus::Solved, 'solved_at' => Date::now()]);
                $this->audit($ticket, 'support.plan_changed', ['to' => $plan->code]);
                Notification::make()->success()->title(__('admin.support.plan_applied'))->send();
            });
    }

    /** @param  array<string, mixed>  $data */
    private function audit(SupportTicket $ticket, string $action, array $data = []): void
    {
        $user = auth()->user();
        app(TenantContext::class)->run($ticket->tenant_id, fn () => app(AuditLogger::class)->log($action, $ticket, $user instanceof User ? $user : null, $data));
    }

    private function requestedPlan(): ?Plan
    {
        $ticket = $this->current();
        $id = $ticket?->kind === SupportTicket::KIND_PLAN_CHANGE ? ($ticket->meta['to_plan_id'] ?? null) : null;

        return $id === null ? null : Plan::query()->find($id);
    }
}
