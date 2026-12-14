<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\PurchaseOrders\Pages;

use App\Actions\Inventory\PurchaseOrders;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Office\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\User;
use App\Services\Money\Money;
use App\Services\Stock\PurchaseOrderMessage;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Js;
use InvalidArgumentException;

/**
 * BO-PO: the items, the message for the supplier, where the order is, and
 * receiving it into stock line by line.
 *
 * @property PurchaseOrder $record
 */
class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->record->reference().' · '.$this->record->supplier->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('inventory.po.created_on', [
            'branch' => $this->record->branch->name,
            'date' => $this->record->created_at->timezone($this->record->branch->effectiveTimezone())->translatedFormat('j M'),
        ]);
    }

    public function message(): string
    {
        return PurchaseOrderMessage::text($this->record);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('pos.office.inventory.po-view')]);
    }

    protected function getHeaderActions(): array
    {
        $status = $this->record->status;

        return [
            Action::make('status')->label($status->getLabel())->icon($status->getIcon())->color($status->getColor())
                ->badge()->extraAttributes(['tabindex' => '-1', 'style' => 'cursor:default']),
            Action::make('print')->label(__('inventory.po.print'))->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->alpineClickHandler('window.print()'),
            Action::make('cancel')->label(__('inventory.po.cancel'))->color('danger')
                ->visible($status->isOpen())
                ->requiresConfirmation()
                ->modalHeading(__('inventory.po.cancel_confirm', ['po' => $this->record->reference()]))
                ->action(function (PurchaseOrders $orders): void {
                    $orders->cancel($this->record);
                    $this->record->refresh();
                    Notification::make()->success()->title(__('inventory.po.cancelled'))->send();
                }),
        ];
    }

    public function copyAction(): Action
    {
        return Action::make('copy')->label(__('inventory.po.copy'))->icon(Heroicon::OutlinedClipboard)->color('gray')->size('sm')
            ->alpineClickHandler('navigator.clipboard.writeText('.Js::from($this->message()).').then(() => $tooltip('.Js::from(__('inventory.po.copied')).', { timeout: 1500 }))');
    }

    public function telegramAction(): Action
    {
        $handle = ltrim((string) $this->record->supplier->telegram, '@');

        return Action::make('telegram')->label(__('inventory.po.open_telegram'))->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('gray')->size('sm')
            ->visible(preg_match('/^[A-Za-z][A-Za-z0-9_]{3,31}$/', $handle) === 1)
            ->url('https://t.me/'.$handle, shouldOpenInNewTab: true);
    }

    public function markSentAction(): Action
    {
        return Action::make('markSent')->label(__('inventory.po.mark_sent'))->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
            ->visible($this->record->status === PurchaseOrderStatus::Draft)
            ->action(function (PurchaseOrders $orders): void {
                $orders->markSent($this->record);
                Notification::make()->success()->title(__('inventory.po.sent'))->send();
            });
    }

    public function receiveAction(): Action
    {
        $lines = $this->record->lines()->with('stockItem')->get();

        return Action::make('receive')->label(__('inventory.po.receive'))->icon(Heroicon::OutlinedInboxArrowDown)
            ->visible($this->record->status->isOpen())
            ->modalHeading(__('inventory.po.receive_title', ['po' => $this->record->reference()]))
            ->modalDescription(__('inventory.po.receive_note'))
            ->modalSubmitActionLabel(__('inventory.po.receive_save'))
            ->schema($lines->map(fn (PurchaseOrderLine $l) => Grid::make(3)->schema([
                Text::make($l->stockItem->translate('name'))->weight('semibold'),
                TextInput::make("lines.{$l->id}.qty")->label(__('inventory.po.received'))
                    ->numeric()->minValue(0)->required()
                    ->default($l->stockItem->unit->displayQty($l->qty))
                    ->suffix($l->stockItem->unit->displayUnit()),
                TextInput::make("lines.{$l->id}.cost")->label(__('inventory.cost_per', ['unit' => $l->stockItem->unit->displayUnit()]))
                    ->numeric()->minValue(0)->required()->prefix('$')
                    ->default(Money::centsToDecimalString($l->unit_cost_usd_cents)),
            ]))->all())
            ->action(function (array $data, PurchaseOrders $orders) use ($lines): void {
                $received = [];

                foreach ($lines as $l) {
                    $row = $data['lines'][$l->id] ?? null;
                    if (is_array($row)) {
                        $received[$l->id] = [
                            'received_qty' => $l->stockItem->unit->toBase((string) $row['qty']),
                            'unit_cost_usd_cents' => (int) round((float) $row['cost'] * 100),
                        ];
                    }
                }

                $user = auth()->user();

                try {
                    $orders->receive($this->record, $received, $user instanceof User ? $user : null);
                } catch (InvalidArgumentException) {
                    Notification::make()->danger()->title(__('inventory.po.closed'))->send();

                    return;
                }

                $this->record->refresh();
                Notification::make()->success()->title(__('inventory.po.received_done'))->send();
            });
    }
}
