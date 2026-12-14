<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\TaxDocuments;

use App\Enums\EInvoiceStatus;
use App\Enums\TaxDocumentType;
use App\Filament\Office\Resources\TaxDocuments\Pages\ListTaxDocuments;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\TaxDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Issued receipts, tax invoices and credit notes (read-only: they never change). */
class TaxDocumentResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = TaxDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 15;

    protected static function labelKey(): string
    {
        return 'tax_document';
    }

    protected static function navigationGroupKey(): string
    {
        return 'sales';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['order', 'branch']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('office.tax_documents.number'))->searchable(),
                TextColumn::make('type')->label(__('office.tax_documents.type'))->badge()
                    ->color(fn (TaxDocumentType $state): string => match ($state) {
                        TaxDocumentType::Invoice => 'primary',
                        TaxDocumentType::CreditNote => 'danger',
                        TaxDocumentType::Receipt => 'gray',
                    }),
                TextColumn::make('order.number')->label(__('office.tax_documents.order'))
                    ->formatStateUsing(fn (TaxDocument $record): string => $record->order->displayNumber()),
                TextColumn::make('buyer')->label(__('office.tax_documents.buyer'))
                    ->state(fn (TaxDocument $record): ?string => $record->buyer === null ? null : trim(($record->buyer['name'] ?? '').' '.($record->buyer['vat_tin'] ?? '')))
                    ->placeholder('—'),
                Fields::usdColumn('total_usd_cents')->label(__('office.tax_documents.total')),
                Fields::khrColumn('total_khr'),
                TextColumn::make('branch.name')->label(Fields::label('branch'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('issued_at')->label(__('office.tax_documents.issued'))->dateTime(timezone: 'Asia/Phnom_Penh')->sortable(),
                TextColumn::make('einvoice_status')->label(__('office.tax_documents.einvoice'))->badge()
                    ->color(fn (EInvoiceStatus $state): string => match ($state) {
                        EInvoiceStatus::Accepted, EInvoiceStatus::Submitted => 'success',
                        EInvoiceStatus::Rejected, EInvoiceStatus::Failed => 'danger',
                        EInvoiceStatus::Pending => 'warning',
                        EInvoiceStatus::None => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('office.tax_documents.type'))->options(TaxDocumentType::class),
                SelectFilter::make('branch_id')->label(Fields::label('branch'))->relationship('branch', 'name'),
                SelectFilter::make('einvoice_status')->label(__('office.tax_documents.einvoice'))->options(EInvoiceStatus::class),
            ])
            ->recordActions([
                Action::make('print')->label(__('office.tax_documents.print'))->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (TaxDocument $record): string => route('tax-documents.print', $record), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTaxDocuments::route('/')];
    }
}
