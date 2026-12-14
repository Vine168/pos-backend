<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Services\Money\MoneyFormatter;

/**
 * The text for the supplier on BO-PO ("Message sent to supplier"):
 *
 *   Mlob Café · PO-0032 · deliver Mon 14 Dec
 *   Fresh milk 20 L · Tapioca pearls 5 kg · Condensed milk 12 can
 *   Total $63.40 · pay cash on delivery
 *
 * The owner copies it or opens the supplier's Telegram chat; the app does not
 * send it itself.
 */
final class PurchaseOrderMessage
{
    public static function text(PurchaseOrder $order): string
    {
        $order->loadMissing(['lines.stockItem', 'supplier', 'branch.tenant']);

        $head = array_filter([
            $order->branch->tenant->name,
            $order->reference(),
            $order->expected_on ? __('inventory.po.deliver_on', ['date' => $order->expected_on->translatedFormat('D j M')]) : null,
        ]);

        $items = $order->lines->map(fn (PurchaseOrderLine $l): string => $l->stockItem->translate('name').' '.$l->stockItem->unit->displayQty($l->qty).' '.$l->stockItem->unit->displayUnit())->join(' · ');

        $foot = array_filter([
            __('inventory.po.total_is', ['total' => MoneyFormatter::usd($order->total_usd_cents)]),
            $order->supplier->payment_terms ? __('inventory.po.pays', ['terms' => $order->supplier->payment_terms]) : null,
        ]);

        return implode("\n", array_filter([implode(' · ', $head), $items, implode(' · ', $foot), $order->note]));
    }
}
