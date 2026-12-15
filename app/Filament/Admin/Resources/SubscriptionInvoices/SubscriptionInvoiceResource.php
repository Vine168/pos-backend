<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubscriptionInvoices;

use App\Actions\Billing\ExtendInvoiceDue;
use App\Actions\Billing\MarkInvoicePaid;
use App\Actions\Billing\SendInvoiceReminder;
use App\Actions\Billing\VoidInvoice;
use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\Admin\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Billing\BillingClock;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;

/** The platform's invoices to shops. Payments are recorded here by hand (no online collection). */
class SubscriptionInvoiceResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = SubscriptionInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.invoices');
    }

    protected static function labelKey(): string
    {
        return 'subscription_invoice';
    }

    protected static function navigationGroupKey(): string
    {
        return 'platform';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $overdue = SubscriptionInvoice::query()->where('status', SubscriptionInvoiceStatus::Open)->whereDate('due_on', '<', today())->count();

        return $overdue > 0 ? (string) $overdue : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['tenant', 'markedPaidBy']))
            ->defaultSort('id', 'desc')
            ->searchPlaceholder(__('admin.invoices.search'))
            ->columns([
                TextColumn::make('number')->label(__('admin.invoices.invoice'))->weight('semibold')->searchable(),
                TextColumn::make('tenant.name')->label(__('admin.clients.client'))->searchable()
                    ->url(fn (SubscriptionInvoice $record): string => TenantResource::getUrl('view', ['record' => $record->tenant_id])),
                TextColumn::make('plan_name')->label(__('admin.invoices.items'))->state(fn (SubscriptionInvoice $record): ?string => $record->translate('plan_name')),
                Fields::usdColumn('amount_usd_cents')->label(__('admin.invoices.amount')),
                TextColumn::make('issued_on')->label(__('admin.invoices.issued'))->date('j M')->sortable(),
                TextColumn::make('standing')->label(__('billing.status'))
                    ->state(fn (SubscriptionInvoice $record): string => self::standing($record)[0])
                    ->badge()
                    ->color(fn (SubscriptionInvoice $record): string => self::standing($record)[1])
                    ->icon(fn (SubscriptionInvoice $record): Heroicon => match (self::standing($record)[1]) {
                        'success' => Heroicon::CheckCircle,
                        'danger' => Heroicon::ExclamationTriangle,
                        'gray' => Heroicon::MinusCircle,
                        default => Heroicon::Clock,
                    }),
                TextColumn::make('paid_reference')->label(__('office.invoices.reference'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('markedPaidBy.name')->label(__('office.invoices.marked_by'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tenant_id')->label(__('admin.clients.client'))->relationship('tenant', 'name')->searchable(),
            ])
            ->recordActions([
                self::remindAction(),
                ActionGroup::make([
                    Action::make('markPaid')
                        ->label(__('office.invoices.mark_paid'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->visible(fn (SubscriptionInvoice $record): bool => $record->status === SubscriptionInvoiceStatus::Open)
                        ->schema([
                            Select::make('method')->label(__('office.invoices.method'))
                                ->options(collect(['bank_transfer', 'aba', 'khqr', 'cash', 'other'])->mapWithKeys(fn (string $m): array => [$m => __('billing.methods.'.$m)])->all())
                                ->required(),
                            TextInput::make('reference')->label(__('office.invoices.reference'))->maxLength(255),
                            DatePicker::make('paid_on')->label(__('billing.paid_on'))->default(today())->maxDate(today())->required(),
                        ])
                        ->action(function (SubscriptionInvoice $record, array $data): void {
                            /** @var User $admin */
                            $admin = auth()->user();
                            app(MarkInvoicePaid::class)->handle($record, $admin, (string) $data['method'], $data['reference'] ?? null, CarbonImmutable::parse($data['paid_on'], 'Asia/Phnom_Penh')->setTime(12, 0));
                            Notification::make()->success()->title(__('office.invoices.marked'))->send();
                        }),
                    Action::make('extendDue')
                        ->label(__('admin.extend.due'))
                        ->icon(Heroicon::OutlinedCalendarDays)
                        ->color('gray')
                        ->visible(fn (SubscriptionInvoice $record): bool => $record->status === SubscriptionInvoiceStatus::Open)
                        ->modalDescription(fn (SubscriptionInvoice $record): string => __('admin.extend.due_help', ['date' => $record->due_on->translatedFormat('j M Y')]))
                        ->schema(TenantResource::extendFields())
                        ->action(function (SubscriptionInvoice $record, array $data): void {
                            /** @var User $admin */
                            $admin = auth()->user();
                            $invoice = app(ExtendInvoiceDue::class)->handle($record, (int) $data['days'], (string) $data['reason'], $admin);
                            Notification::make()->success()->title(__('admin.extend.due_done', ['date' => $invoice->due_on->translatedFormat('j M Y')]))->send();
                        }),
                    Action::make('void')
                        ->label(__('office.invoices.void'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (SubscriptionInvoice $record): bool => $record->status === SubscriptionInvoiceStatus::Open)
                        ->requiresConfirmation()
                        ->schema([TextInput::make('reason')->label(__('office.invoices.reason'))->required()->maxLength(255)])
                        ->action(function (SubscriptionInvoice $record, array $data): void {
                            /** @var User $admin */
                            $admin = auth()->user();
                            app(VoidInvoice::class)->handle($record, $admin, (string) $data['reason']);
                        }),
                ]),
            ]);
    }

    /**
     * "Overdue 9 days", "Reminder sent", "Paid 1 Dec", "To pay", "Void".
     *
     * @return array{0: string, 1: string}
     */
    public static function standing(SubscriptionInvoice $invoice): array
    {
        $days = (int) BillingClock::date($invoice->due_on)->diffInDays(BillingClock::today(), false);

        return match (true) {
            $invoice->status === SubscriptionInvoiceStatus::Paid => [__('admin.invoices.paid_on', ['date' => $invoice->paid_at?->setTimezone('Asia/Phnom_Penh')->translatedFormat('j M') ?? '']), 'success'],
            $invoice->status === SubscriptionInvoiceStatus::Void => [__('enums.SubscriptionInvoiceStatus.void'), 'gray'],
            $days > 0 => [trans_choice('admin.invoices.overdue_days', $days, ['n' => $days]), 'danger'],
            $invoice->reminded_at !== null => [__('admin.invoices.reminded'), 'info'],
            default => [__('enums.SubscriptionInvoiceStatus.open'), 'warning'],
        };
    }

    public static function remindAction(): Action
    {
        return Action::make('remind')
            ->label(__('admin.invoices.remind'))
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('gray')
            ->visible(fn (SubscriptionInvoice $record): bool => $record->status === SubscriptionInvoiceStatus::Open)
            ->requiresConfirmation()
            ->modalDescription(fn (SubscriptionInvoice $record): string => __('admin.invoices.remind_help', ['shop' => $record->tenant->name]))
            ->action(function (SubscriptionInvoice $record): void {
                /** @var User $admin */
                $admin = auth()->user();
                try {
                    $n = app(SendInvoiceReminder::class)->handle($record, $admin);
                    Notification::make()->success()->title(trans_choice('admin.invoices.reminder_sent', $n, ['n' => $n]))->send();
                } catch (RuntimeException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptionInvoices::route('/')];
    }
}
