<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Models\Category;
use App\Models\Product;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;

/**
 * BO-Import: products from a CSV file or an Excel workbook (.xlsx).
 * read → match columns → review each row → import the rows without problems.
 * Runs in the tenant in context.
 */
final class ProductImport
{
    public const int MAX_ROWS = 1000;

    /** Columns we can fill; name_en and price are needed. */
    public const array FIELDS = ['name_en', 'name_km', 'category', 'price', 'barcode'];

    public const array REQUIRED = ['name_en', 'price'];

    public const string READY = 'ready';

    public const string CHECK = 'check';

    public const string FIX = 'fix';

    /** Header words that point at a field, lowercase. */
    private const array GUESSES = [
        'name_km' => ['khmer', 'km', 'ឈ្មោះខ្មែរ', 'ខ្មែរ', 'name (km)', 'name km'],
        'name_en' => ['name', 'item', 'product', 'english', 'name (en)', 'name en', 'ឈ្មោះ'],
        'category' => ['category', 'type', 'group', 'ប្រភេទ'],
        'price' => ['price', 'usd', 'price (usd)', '$', 'តម្លៃ'],
        'barcode' => ['barcode', 'sku', 'code', 'លេខកូដ'],
    ];

    /**
     * Reads a CSV or an Excel workbook (.xlsx: its first sheet).
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public static function read(string $path, ?string $extension = null): array
    {
        $head = (string) @file_get_contents($path, length: 4);
        if (strtolower((string) $extension) === 'xlsx' || $head === "PK\x03\x04") {
            return self::finish(self::xlsxLines($path));
        }

        $raw = file_get_contents($path);

        if ($raw === false || trim($raw) === '') {
            throw new RuntimeException(__('import.errors.empty'));
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;

        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new RuntimeException(__('import.errors.encoding'));
        }

        $firstLine = strtok($raw, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d): int => substr_count($firstLine, $d))->first();

        $handle = fopen('php://temp', 'r+b');
        if ($handle === false) {
            throw new RuntimeException(__('import.errors.empty'));
        }
        fwrite($handle, $raw);
        rewind($handle);

        $lines = [];
        while (($line = fgetcsv($handle, null, (string) $delimiter, '"', '')) !== false) {
            if ($line === [null] || implode('', array_map('strval', $line)) === '') {
                continue;
            }
            $lines[] = array_map(fn ($cell): string => trim((string) $cell), $line);
            if (count($lines) > self::MAX_ROWS + 1) {
                fclose($handle);
                throw new RuntimeException(__('import.errors.too_many', ['max' => self::MAX_ROWS]));
            }
        }
        fclose($handle);

        return self::finish($lines);
    }

    /**
     * @param  list<list<string>>  $lines
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    private static function finish(array $lines): array
    {
        if (count($lines) < 2) {
            throw new RuntimeException(__('import.errors.no_rows'));
        }

        $headers = array_shift($lines);

        return ['headers' => array_values($headers), 'rows' => $lines];
    }

    /**
     * The first sheet of a workbook, row by row (openspout streams it).
     *
     * @return list<list<string>>
     */
    private static function xlsxLines(string $path): array
    {
        $reader = new XlsxReader;

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new RuntimeException(__('import.errors.unreadable'));
        }

        $lines = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line = array_map(fn ($cell): string => self::cellText($cell->getValue()), $row->getCells());
                    if (implode('', $line) === '') {
                        continue;
                    }
                    $lines[] = $line;
                    if (count($lines) > self::MAX_ROWS + 1) {
                        throw new RuntimeException(__('import.errors.too_many', ['max' => self::MAX_ROWS]));
                    }
                }
                break; // the first sheet only
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable) {
            throw new RuntimeException(__('import.errors.unreadable'));
        } finally {
            $reader->close();
        }

        if ($lines === []) {
            throw new RuntimeException(__('import.errors.empty'));
        }

        return $lines;
    }

    /** A cell as the text a person sees: whole numbers without ".0" or "E+12" (barcodes), dates as Y-m-d. */
    private static function cellText(mixed $value): string
    {
        return trim(match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => sprintf('%.0f', $value),
            is_float($value) => rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'),
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => '',
        });
    }

    /**
     * Field → column index, guessed from the header row.
     *
     * @param  list<string>  $headers
     * @return array<string, int|null>
     */
    public static function guess(array $headers): array
    {
        $mapping = array_fill_keys(self::FIELDS, null);
        $taken = [];

        foreach (self::GUESSES as $field => $words) {
            foreach ($headers as $i => $header) {
                $h = mb_strtolower(trim($header));
                if (in_array($i, $taken, true) || $h === '') {
                    continue;
                }
                foreach ($words as $word) {
                    if ($h === $word || str_contains($h, $word)) {
                        $mapping[$field] = $i;
                        $taken[] = $i;

                        continue 3;
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Every row with what it would become and whether it can be imported.
     * Row numbers count the header as row 1, as in the spreadsheet.
     *
     * @param  list<list<string>>  $rows
     * @param  array<string, int|string|null>  $mapping
     * @return list<array{row: int, name_en: string, name_km: string, category: string, price: int|null, barcode: string, status: string, note: string|null}>
     */
    public static function review(array $rows, array $mapping): array
    {
        $cell = fn (array $row, string $field): string => ($i = $mapping[$field] ?? null) === null || $i === '' ? '' : trim((string) ($row[(int) $i] ?? ''));
        $existing = Product::query()->get(['id', 'name'])
            ->map(fn (Product $p): string => mb_strtolower(trim((string) $p->translate('name', 'en'))))
            ->filter()->flip();
        $seen = [];
        $out = [];

        foreach ($rows as $i => $row) {
            $number = $i + 2;
            $name = mb_substr($cell($row, 'name_en'), 0, 255);
            $price = self::price($cell($row, 'price'));
            $key = mb_strtolower($name);

            [$status, $note] = match (true) {
                $name === '' => [self::FIX, __('import.notes.no_name')],
                $cell($row, 'price') === '' => [self::FIX, __('import.notes.no_price')],
                $price === null => [self::FIX, __('import.notes.bad_price', ['value' => $cell($row, 'price')])],
                isset($seen[$key]) => [self::FIX, __('import.notes.duplicate', ['row' => $seen[$key]])],
                isset($existing[$key]) => [self::FIX, __('import.notes.exists')],
                $cell($row, 'name_km') === '' => [self::CHECK, __('import.notes.no_khmer')],
                default => [self::READY, null],
            };

            if ($name !== '' && ! isset($seen[$key])) {
                $seen[$key] = $number;
            }

            $out[] = [
                'row' => $number,
                'name_en' => $name,
                'name_km' => mb_substr($cell($row, 'name_km'), 0, 255),
                'category' => mb_substr($cell($row, 'category'), 0, 255),
                'price' => $price,
                'barcode' => mb_substr($cell($row, 'barcode'), 0, 64),
                'status' => $status,
                'note' => $note,
            ];
        }

        return $out;
    }

    /**
     * Adds the rows that are ready or only need a check; rows to fix are skipped.
     * Categories are matched by English name, or made.
     *
     * @param  list<array{row: int, name_en: string, name_km: string, category: string, price: int|null, barcode: string, status: string, note: string|null}>  $reviewed
     * @return int products added
     */
    public static function import(array $reviewed): int
    {
        $rows = array_values(array_filter($reviewed, fn (array $r): bool => $r['status'] !== self::FIX && $r['price'] !== null));

        return DB::transaction(function () use ($rows): int {
            $categories = Category::query()->get()
                ->keyBy(fn (Category $c): string => mb_strtolower(trim((string) $c->translate('name', 'en'))));
            $categorySort = (int) Category::query()->max('sort');
            $sort = (int) Product::query()->max('sort');

            foreach ($rows as $row) {
                $categoryId = null;
                if ($row['category'] !== '') {
                    $key = mb_strtolower($row['category']);
                    $category = $categories->get($key) ?? Category::query()->create(['name' => ['en' => $row['category']], 'sort' => ++$categorySort]);
                    $categories->put($key, $category);
                    $categoryId = $category->id;
                }

                Product::query()->create([
                    'category_id' => $categoryId,
                    'name' => array_filter(['en' => $row['name_en'], 'km' => $row['name_km']], fn (string $v): bool => $v !== ''),
                    'price_usd_cents' => $row['price'],
                    'barcode' => $row['barcode'] !== '' ? $row['barcode'] : null,
                    'sort' => ++$sort,
                ]);
            }

            return count($rows);
        });
    }

    /** "$1.75", "1.75", "1,75" → 175 cents; null when not a price (up to $100,000). */
    public static function price(string $value): ?int
    {
        $clean = str_replace(['$', 'USD', 'usd', ' ', "\u{00A0}"], '', $value);
        if (preg_match('/^\d{1,6},\d{1,2}$/', $clean)) {
            $clean = str_replace(',', '.', $clean);
        }

        if (! preg_match('/^\d{1,6}(\.\d{1,2})?$/', $clean)) {
            return null;
        }

        [$dollars, $fraction] = array_pad(explode('.', $clean, 2), 2, '');
        $cents = (int) $dollars * 100 + (int) str_pad($fraction, 2, '0');

        return $cents <= 10_000_000 ? $cents : null;
    }
}
