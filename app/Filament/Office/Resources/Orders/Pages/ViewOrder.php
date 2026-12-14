<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Orders\Pages;

use App\Actions\TaxDocuments\IssueTaxDocument;
use App\Data\Pos\BuyerInput;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Filament\Office\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issueTaxDocument')
                ->label(__('office.tax_documents.issue'))
                ->icon(Heroicon::OutlinedDocumentText)
                ->visible(fn (Order $record): bool => in_array($record->status, [OrderStatus::Paid, OrderStatus::Refunded], true))
                ->modalDescription(__('office.tax_documents.issue_help'))
                ->schema([
                    TextInput::make('name')->label(__('office.tax_documents.buyer_name'))->maxLength(255)->requiredWith('vat_tin'),
                    TextInput::make('vat_tin')->label(__('office.tax_documents.buyer_vat_tin'))->maxLength(32)->regex('/^[A-Za-z0-9\-]+$/'),
                    TextInput::make('address')->label(__('office.tax_documents.buyer_address'))->maxLength(500),
                    TextInput::make('phone')->label(__('office.tax_documents.buyer_phone'))->maxLength(32),
                ])
                ->action(function (Order $record, array $data): void {
                    /** @var User $user */
                    $user = auth()->user();

                    try {
                        $document = app(IssueTaxDocument::class)->forOrder($record, BuyerInput::fromArray($data), user: $user);
                    } catch (ApiException $e) {
                        Notification::make()->danger()->title($e->userMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('office.tax_documents.issued_ok', ['number' => $document->number]))
                        ->actions([Action::make('print')->label(__('office.tax_documents.print'))->url(route('tax-documents.print', $document), shouldOpenInNewTab: true)])
                        ->send();
                }),
        ];
    }
}
