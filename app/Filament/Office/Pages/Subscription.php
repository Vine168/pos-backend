<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Filament\Office\Clusters\SettingsCluster;
use App\Models\Subscription as SubscriptionModel;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * The shop's plan, standing, limits and invoices, with how to pay. Reachable
 * by the owner even while the shop is suspended for an unpaid invoice.
 */
class Subscription extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 100;

    protected static ?string $slug = 'subscription';

    protected static ?string $cluster = SettingsCluster::class;

    protected string $view = 'filament.office.pages.subscription';

    public static function getNavigationLabel(): string
    {
        return __('billing.page_title');
    }

    public function getTitle(): string
    {
        return __('billing.page_title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // BO-Staff: billing & subscription is the owner's.
        return $user instanceof User && $user->isOwner();
    }

    public function subscription(): ?SubscriptionModel
    {
        return SubscriptionModel::query()->with('plan')->first();
    }

    /** @return Collection<int, SubscriptionInvoice> */
    public function invoices(): Collection
    {
        return SubscriptionInvoice::query()->orderByDesc('period_start')->orderByDesc('id')->limit(24)->get();
    }

    /** @return array{branches: array{used: int, max: int|null}, devices: array{used: int, max: int|null}} */
    public function usage(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return PlanLimits::usage($user->tenant);
    }
}
