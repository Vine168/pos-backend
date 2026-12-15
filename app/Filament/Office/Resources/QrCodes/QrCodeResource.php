<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\QrCodes;

use App\Enums\Module;
use App\Filament\Office\Pages\QrMenuSettings;
use App\Filament\Office\Resources\QrCodes\Pages\ManageQrCodes;
use App\Filament\Office\Resources\QrCodes\Pages\PrintQrCodes;
use App\Filament\Support\Fields;
use App\Filament\Support\RequiresModule;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrMenu\QrImage;
use App\Services\Time\BusinessDay;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\HtmlString;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** BO-QR-Codes: the table and counter codes of the QR menu, opened from QR menu ordering. */
class QrCodeResource extends Resource
{
    use RequiresModule;
    use TranslatedLabels;

    protected static ?string $model = QrCode::class;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?int $navigationSort = 18;

    protected static ?string $slug = 'qr-codes';

    protected static function labelKey(): string
    {
        return 'qr_code';
    }

    protected static function navigationGroupKey(): string
    {
        return 'settings';
    }

    protected static function requiredModule(): Module
    {
        return Module::QrMenu;
    }

    /** Owners reach the codes from QR menu ordering; managers, who cannot open it, get the list in the menu. */
    public static function shouldRegisterNavigation(): bool
    {
        return ! QrMenuSettings::canAccess() && static::canAccess();
    }

    public static function hasTables(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->tenant?->hasModule(Module::Restaurant) === true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))
                ->required()
                ->live(),
            Radio::make('kind')->label(__('settings.qr_codes.type'))
                ->options([QrCode::KIND_TABLE => __('settings.qr_codes.kind_table'), QrCode::KIND_COUNTER => __('settings.qr_codes.kind_counter')])
                ->default(QrCode::KIND_TABLE)
                ->required()
                ->live(),
            Select::make('table_id')->label(Fields::label('table'))
                ->visible(fn (Get $get): bool => self::hasTables() && $get('kind') === QrCode::KIND_TABLE)
                ->options(fn (Get $get) => DiningTable::query()->where('branch_id', $get('branch_id'))->where('active', true)->orderBy('sort')->orderBy('name')->pluck('name', 'id'))
                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if ($value !== null && ! DiningTable::query()->whereKey($value)->where('branch_id', $get('branch_id'))->exists()) {
                        $fail(__('errors.table_not_found'));
                    }
                }]),
            TextInput::make('label')->label(__('settings.qr_codes.name'))->maxLength(64)->placeholder(__('office.qr.label_hint')),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch.tenant', 'diningTable']))
            ->defaultSort(fn ($query) => $query->orderByDesc('active')->orderByDesc('kind')->orderByRaw('length(label)')->orderBy('label')->orderBy('id'))
            ->searchPlaceholder(__('settings.qr_codes.search'))
            ->columns([
                TextColumn::make('label')->label(__('settings.qr_codes.name'))
                    ->state(fn (QrCode $record): string => $record->name())
                    ->weight('semibold')
                    ->searchable(),
                TextColumn::make('kind')->label(__('settings.qr_codes.type'))
                    ->formatStateUsing(fn (string $state): string => $state === QrCode::KIND_COUNTER ? __('settings.qr_codes.kind_counter') : __('settings.qr_codes.kind_table')),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('last_scanned_at')->label(__('settings.qr_codes.last_scan'))
                    ->state(fn (QrCode $record): string => self::lastScan($record))
                    ->color('gray'),
                TextColumn::make('orders_today')->label(__('settings.qr_codes.orders_today'))
                    ->state(fn (QrCode $record): int => Order::query()->where('qr_code_id', $record->id)->where('business_date', self::businessDate($record->branch))->count())
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('active')->label(__('settings.qr_codes.status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('settings.qr_codes.active') : __('settings.qr_codes.disabled'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->icon(fn (bool $state): Heroicon => $state ? Heroicon::CheckCircle : Heroicon::MinusCircle),
            ])
            ->filters([SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name')])
            ->recordActions([
                ActionGroup::make([
                    Action::make('print')
                        ->label(__('settings.qr_codes.print'))
                        ->icon(Heroicon::OutlinedPrinter)
                        ->url(fn (QrCode $record): string => PrintQrCodes::getUrl(['ids' => (string) $record->id])),
                    Action::make('show')
                        ->label(__('office.qr.show'))
                        ->icon(Heroicon::OutlinedQrCode)
                        ->modalHeading(fn (QrCode $record): string => $record->name())
                        ->modalContent(fn (QrCode $record): HtmlString => new HtmlString(
                            '<div style="max-width:320px;margin:0 auto">'.QrImage::svg($record->url()).'</div>'
                            .'<p style="text-align:center;word-break:break-all;font-size:.85rem">'.e($record->url()).'</p>'
                        ))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel(__('office.qr.close')),
                    Action::make('download')
                        ->label(__('office.qr.download'))
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->action(fn (QrCode $record): StreamedResponse => response()->streamDownload(
                            function () use ($record): void {
                                echo QrImage::svg($record->url());
                            },
                            'qr-'.str($record->name())->slug().'.svg',
                            ['Content-Type' => 'image/svg+xml'],
                        )),
                    Action::make('regenerate')
                        ->label(__('office.qr.regenerate'))
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription(__('office.qr.regenerate_help'))
                        ->action(function (QrCode $record): void {
                            $record->code = QrCode::newCode();
                            $record->save();
                            Notification::make()->success()->title(__('office.qr.regenerated'))->send();
                        }),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('printSelected')
                    ->label(__('settings.qr_codes.print_selected'))
                    ->icon(Heroicon::OutlinedPrinter)
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, Component $livewire) => $livewire->redirect(PrintQrCodes::getUrl(['ids' => implode(',', $records->modelKeys())]))),
            ])
            ->emptyStateHeading(__('settings.qr_codes.empty'));
    }

    private static function lastScan(QrCode $record): string
    {
        if ($record->last_scanned_at === null) {
            return '—';
        }

        $at = $record->last_scanned_at->copy()->setTimezone($record->branch->effectiveTimezone());
        $now = Date::now()->setTimezone($at->getTimezone());

        return match (true) {
            $at->isSameDay($now) => $at->format('H:i'),
            $at->isSameDay($now->copy()->subDay()) => __('settings.qr_codes.yesterday'),
            default => $at->translatedFormat('j M'),
        };
    }

    public static function businessDate(Branch $branch): string
    {
        return BusinessDay::for(
            Date::now(),
            $branch->effectiveTimezone(),
            substr((string) $branch->business_day_cutoff, 0, 5) ?: '04:00',
        )->toDateString();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageQrCodes::route('/'),
            'print' => PrintQrCodes::route('/print'),
        ];
    }
}
