<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubscriptionInvoices;

use App\Actions\Billing\MarkInvoicePaid;
use App\Actions\Billing\VoidInvoice;
use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\Admin\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** The platform's invoices to shops. Payments are recorded here by hand (no online collection). */
class SubscriptionInvoiceResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = SubscriptionInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static ?int $navigationSort = 30;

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
            ->columns([
                TextColumn::make('number')->label(__('billing.number'))->searchable(),
                TextColumn::make('tenant.name')->label(__('office.resources.tenant.singular'))->searchable(),
                TextColumn::make('plan_name')->label(__('billing.plan'))->state(fn (SubscriptionInvoice $record): ?string => $record->translate('plan_name')),
                TextColumn::make('period_start')->label(__('billing.period'))->date(),
                Fields::usdColumn('amount_usd_cents')->label(__('billing.amount')),
                TextColumn::make('due_on')->label(__('billing.due'))->date()->sortable()
                    ->color(fn (SubscriptionInvoice $record): ?string => $record->status === SubscriptionInvoiceStatus::Open && $record->due_on->isPast() ? 'danger' : null),
                TextColumn::make('status')->label(__('billing.status'))->badge()
                    ->color(fn (SubscriptionInvoiceStatus $state): string => match ($state) {
                        SubscriptionInvoiceStatus::Paid => 'success',
                        SubscriptionInvoiceStatus::Open => 'warning',
                        SubscriptionInvoiceStatus::Void => 'gray',
                    }),
                TextColumn::make('paid_at')->label(__('billing.paid_on'))->dateTime(timezone: 'Asia/Phnom_Penh')->placeholder('—'),
                TextColumn::make('paid_reference')->label(__('office.invoices.reference'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('markedPaidBy.name')->label(__('office.invoices.marked_by'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('billing.status'))->options(SubscriptionInvoiceStatus::class),
                SelectFilter::make('tenant_id')->label(__('office.resources.tenant.singular'))->relationship('tenant', 'name')->searchable(),
            ])
            ->recordActions([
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
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptionInvoices::route('/')];
    }
}
