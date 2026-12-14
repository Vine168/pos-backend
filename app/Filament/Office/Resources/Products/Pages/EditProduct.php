<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\Pages;

use App\Enums\OrderStatus;
use App\Filament\Office\Resources\Products\ProductForm;
use App\Filament\Office\Resources\Products\ProductResource;
use App\Models\AuditLog;
use App\Models\ModifierGroup;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RecipeLine;
use App\Models\User;
use App\Services\Time\BusinessDay;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * BO-Product-Edit.
 *
 * @property Product $record
 */
class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    public static bool $formActionsAreSticky = true;

    public function getTitle(): string|Htmlable
    {
        return (string) $this->record->translate('name');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $edit = AuditLog::query()
            ->where('subject_type', $this->record->getMorphClass())
            ->where('subject_id', $this->record->getKey())
            ->where('action', 'like', 'product.%')
            ->latest('created_at')
            ->with('actor')
            ->first();
        $actor = $edit?->actor;
        $tz = auth()->user() instanceof User ? (auth()->user()->tenant->timezone ?? config('app.timezone')) : config('app.timezone');
        $when = ($edit->created_at ?? $this->record->updated_at)?->timezone($tz)->translatedFormat('j M');

        return collect([
            $this->record->category?->translate('name'),
            __('products.edit.sold_today', ['n' => number_format($this->soldToday())]),
            $when === null ? null : ($actor !== null && isset($actor->name)
                ? __('products.edit.edited_by', ['name' => $actor->name, 'date' => $when])
                : __('products.edit.edited', ['date' => $when])),
        ])->filter()->join(' · ');
    }

    /** Units of this item on today's paid orders (the shop's business day). */
    private function soldToday(): int
    {
        $tenant = auth()->user() instanceof User ? auth()->user()->tenant : null;

        if ($tenant === null) {
            return 0;
        }

        [$from, $to] = BusinessDay::window(BusinessDay::for(Date::now(), $tenant->timezone)->toDateString(), $tenant->timezone);

        return (int) OrderItem::query()
            ->where('product_id', $this->record->id)
            ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::Paid)->whereBetween('paid_at', [$from, $to]))
            ->sum('qty');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ProductForm::fill($this->record, $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Product $record */
        return ProductForm::save($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('duplicate')->label(__('products.edit.duplicate'))->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
                ->requiresConfirmation()
                ->modalHeading(__('products.edit.duplicate_title'))
                ->modalDescription(__('products.edit.duplicate_note'))
                ->action(fn () => $this->redirect(ProductResource::getUrl('edit', ['record' => $this->duplicate()]))),
            $this->getSaveFormAction()->formId('form'),
            DeleteAction::make()->label(__('products.edit.archive'))->icon(Heroicon::OutlinedArchiveBox)
                ->modalHeading(__('products.edit.archive_title'))
                ->modalDescription(__('products.edit.archive_note')),
            RestoreAction::make(),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('products.edit.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('products.edit.discard'));
    }

    /** A copy with its sizes, groups, recipe and branch settings, hidden until checked. */
    private function duplicate(): Product
    {
        return DB::transaction(function (): Product {
            $source = $this->record->load(['variants', 'modifierGroups', 'recipeLines', 'branchSettings']);
            $copy = $source->replicate(['tenant_id']);
            $copy->name = collect($source->name)->map(fn (string $n): string => __('products.edit.copy_of', ['name' => $n]))->all();
            $copy->barcode = null;
            $copy->sku = null;
            $copy->active = false;
            $copy->save();

            $variants = [];
            foreach ($source->variants as $variant) {
                /** @var ProductVariant $variant */
                $new = $variant->replicate(['tenant_id', 'product_id']);
                $new->product_id = $copy->id;
                $new->barcode = null;
                $new->sku = null;
                $new->save();
                $variants[$variant->id] = $new->id;
            }

            $copy->modifierGroups()->sync($source->modifierGroups->mapWithKeys(fn (ModifierGroup $g): array => [$g->id => ['sort' => (int) $g->getRelationValue('pivot')?->getAttribute('sort')]])->all());

            foreach ($source->recipeLines as $line) {
                /** @var RecipeLine $line */
                $copy->recipeLines()->create(['variant_id' => $line->variant_id === null ? null : $variants[$line->variant_id] ?? null, 'stock_item_id' => $line->stock_item_id, 'qty' => $line->qty, 'sort' => $line->sort]);
            }

            foreach ($source->branchSettings as $setting) {
                $copy->branchSettings()->create(['branch_id' => $setting->branch_id, 'available' => $setting->available, 'price_usd_cents_override' => $setting->price_usd_cents_override, 'price_khr_override' => $setting->price_khr_override]);
            }

            return $copy;
        });
    }
}
