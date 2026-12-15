<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\QrCodes\Pages;

use App\Filament\Office\Resources\QrCodes\QrCodeResource;
use App\Models\QrCode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\QrMenu\QrImage;
use App\Services\QrMenu\QrOrdering;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;

/**
 * QR-Tent-Print: A4 table tents (fold in half, the top half upside down) for
 * the chosen codes, printed from the browser (Save as PDF works there too).
 */
class PrintQrCodes extends Page
{
    protected static string $resource = QrCodeResource::class;

    protected string $view = 'pos.office.qr-codes.print';

    /** Comma-separated code ids; empty = every active code. */
    #[Url]
    public string $ids = '';

    /** @var list<string> */
    public array $languages = ['en', 'km', 'zh'];

    public bool $showLogo = true;

    public bool $khqrLine = false;

    public function mount(): void
    {
        $this->languages = array_values(array_unique(['en', ...QrOrdering::settings($this->tenant())['languages']]));
    }

    public function getTitle(): string|Htmlable
    {
        return __('settings.qr_codes.print_title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('settings.qr_codes.print_help');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label(__('settings.qr_codes.title'))->color('gray')->url(QrCodeResource::getUrl()),
            Action::make('printNow')->label(__('settings.qr_codes.print_now'))->icon('heroicon-o-printer')
                ->extraAttributes(['onclick' => 'window.print()'])
                ->visible(fn (): bool => $this->codes()->isNotEmpty()),
        ];
    }

    /** @return Collection<int, QrCode> */
    public function codes(): Collection
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', $this->ids))));

        return QrCode::query()
            ->with(['branch', 'diningTable'])
            ->when($ids !== [], fn ($q) => $q->whereKey($ids), fn ($q) => $q->where('active', true))
            ->orderBy('branch_id')->orderByDesc('kind')->orderByRaw('length(label)')->orderBy('label')->orderBy('id')
            ->get();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tenant = $this->tenant();
        $accent = QrOrdering::settings($tenant)['accent'];

        return [
            'tenant' => $tenant,
            'logo' => $this->showLogo && $tenant->logo_path !== null ? Storage::disk('public')->url($tenant->logo_path) : null,
            'accent' => is_string($accent) ? QrOrdering::usableAccent($accent) : null,
            'tents' => $this->codes()->map(fn (QrCode $qr): array => [
                'name' => $qr->name(),
                'ref' => ($qr->kind === QrCode::KIND_COUNTER ? 'C' : 'T').'-'.str_pad((string) $qr->id, 2, '0', STR_PAD_LEFT),
                'counter' => $qr->kind === QrCode::KIND_COUNTER,
                'active' => $qr->active,
                'svg' => QrImage::svg($qr->url()),
            ]),
        ];
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant instanceof Tenant, 403);

        return $user->tenant;
    }
}
