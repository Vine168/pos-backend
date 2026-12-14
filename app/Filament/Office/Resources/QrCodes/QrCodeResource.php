<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\QrCodes;

use App\Enums\Module;
use App\Filament\Office\Resources\QrCodes\Pages\ManageQrCodes;
use App\Filament\Support\Fields;
use App\Filament\Support\RequiresModule;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\QrCode;
use App\Models\User;
use App\Services\QrMenu\QrImage;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QrCodeResource extends Resource
{
    use RequiresModule;
    use TranslatedLabels;

    protected static ?string $model = QrCode::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?int $navigationSort = 42;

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

    private static function hasTables(): bool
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
            Select::make('table_id')->label(Fields::label('table'))
                ->helperText(__('office.qr.table_help'))
                ->visible(fn (): bool => self::hasTables())
                ->options(fn (Get $get) => DiningTable::query()->where('branch_id', $get('branch_id'))->where('active', true)->orderBy('sort')->orderBy('name')->pluck('name', 'id'))
                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if ($value !== null && ! DiningTable::query()->whereKey($value)->where('branch_id', $get('branch_id'))->exists()) {
                        $fail(__('errors.table_not_found'));
                    }
                }]),
            TextInput::make('label')->label(Fields::label('label'))->maxLength(64)->placeholder(__('office.qr.label_hint')),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'diningTable']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('label')->label(Fields::label('label'))->placeholder('—')->searchable(),
                TextColumn::make('branch.name')->label(Fields::label('branch')),
                TextColumn::make('diningTable.name')->label(Fields::label('table'))->placeholder('—')->visible(fn (): bool => self::hasTables()),
                TextColumn::make('code')->label(__('office.qr.link'))
                    ->formatStateUsing(fn (QrCode $record): string => $record->url())
                    ->copyable()
                    ->copyableState(fn (QrCode $record): string => $record->url()),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->filters([SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name')])
            ->recordActions([
                Action::make('show')
                    ->label(__('office.qr.show'))
                    ->icon(Heroicon::OutlinedQrCode)
                    ->modalHeading(fn (QrCode $record): string => $record->label ?? $record->diningTable->name ?? $record->branch->name)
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
                        'qr-'.str($record->label ?? $record->diningTable->name ?? $record->branch->name)->slug().'.svg',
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
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageQrCodes::route('/')];
    }
}
