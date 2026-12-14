<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kinds of tax documents. */
enum TaxDocumentType: string implements HasLabel
{
    case Receipt = 'receipt';
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return __('enums.'.class_basename(self::class).'.'.$this->value);
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
