<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\Pages;

use App\Filament\Office\Resources\Products\ProductResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Menu\ProductImport;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * BO-Import: 1 upload a CSV or .xlsx, 2 match its columns, 3 review and import.
 * Nothing is added until Import; rows with problems are skipped.
 */
class ImportProducts extends Page
{
    use WithFileUploads;

    protected static string $resource = ProductResource::class;

    protected string $view = 'pos.office.menu.import';

    public int $step = 1;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $fileName = '';

    /** @var list<string> */
    public array $headers = [];

    /** @var list<list<string>> */
    public array $rows = [];

    /** @var array<string, int|string|null> */
    public array $mapping = [];

    public bool $onlyProblems = false;

    public function getTitle(): string|Htmlable
    {
        return __('import.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('import.step', ['n' => $this->step, 'name' => __('import.steps.'.$this->step)]);
    }

    public function updatedFile(): void
    {
        $this->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt,xlsx']], [], ['file' => __('import.file')]);

        try {
            $read = ProductImport::read($this->file->getRealPath(), $this->file->getClientOriginalExtension());
        } catch (RuntimeException $e) {
            $this->addError('file', $e->getMessage());

            return;
        }

        $this->fileName = $this->file->getClientOriginalName();
        $this->headers = $read['headers'];
        $this->rows = $read['rows'];
        $this->mapping = ProductImport::guess($this->headers);
        $this->file = null;
        $this->step = 2;
    }

    public function review(): void
    {
        foreach (ProductImport::REQUIRED as $field) {
            if (($this->mapping[$field] ?? null) === null || $this->mapping[$field] === '') {
                $this->addError('mapping.'.$field, __('import.errors.required_column'));
            }
        }

        if ($this->getErrorBag()->isEmpty()) {
            $this->step = 3;
        }
    }

    /** A sample file with the columns the import reads. */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo "\xEF\xBB\xBF".implode("\r\n", [
                'Name,Khmer name,Category,Price,Barcode',
                'Iced Milk Coffee,កាហ្វេទឹកដោះគោទឹកកក,Coffee,1.75,',
                'Croissant,ក្រូស្សង់,Bakery,1.75,',
            ])."\r\n";
        }, 'products-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function restart(): void
    {
        $this->reset(['file', 'fileName', 'headers', 'rows', 'mapping', 'onlyProblems']);
        $this->step = 1;
    }

    /** @return list<array{row: int, name_en: string, name_km: string, category: string, price: int|null, barcode: string, status: string, note: string|null}> */
    public function reviewed(): array
    {
        return ProductImport::review($this->rows, $this->mapping);
    }

    public function import(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->step !== 3) {
            return;
        }

        $count = ProductImport::import($this->reviewed());
        $user = auth()->user();
        if ($user instanceof User && $user->tenant instanceof Tenant) {
            app(AuditLogger::class)->log('products.imported', $user->tenant, $user, ['count' => $count, 'file' => $this->fileName]);
        }

        Notification::make()->success()->title(trans_choice('import.done', $count, ['n' => $count]))->send();
        $this->redirect(ProductResource::getUrl());
    }
}
