<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\PrinterConnection;
use App\Enums\PrinterRole;
use App\Models\Branch;
use App\Models\Printer;
use App\Services\Audit\AuditLogger;

/** Adds or changes a branch printer (wizard step 6 and Branches & devices). */
final readonly class SavePrinter
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Branch $branch, string $name, PrinterConnection $connection, ?string $address, int $paperWidth, PrinterRole $prints, bool $autoPrint, ?Printer $printer = null): Printer
    {
        $printer ??= new Printer(['branch_id' => $branch->id]);
        $printer->fill([
            'branch_id' => $branch->id,
            'name' => trim($name),
            'connection' => $connection,
            'address' => $address !== null && trim($address) !== '' ? trim($address) : null,
            'paper_width' => in_array($paperWidth, [58, 80], true) ? $paperWidth : 58,
            'prints' => $prints,
            'auto_print' => $autoPrint,
        ])->save();

        $this->audit->log($printer->wasRecentlyCreated ? 'printer.added' : 'printer.changed', $printer, auth()->user(), [], $branch->id);

        return $printer;
    }
}
