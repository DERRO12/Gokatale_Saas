<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Reads a price list pasted from Excel, WhatsApp or a CSV file. Works out the separator and
 * whether there is a header row, cleans prices like "UGX 5,000", and fills in what is missing:
 * a category from the item's name, and whether it is a drink or a bar item.
 */
class ProductImport
{
    public const MAX_ROWS = 2000;

    private const DRINK_WORDS = ['soda', 'water', 'juice', 'tea', 'coffee', 'latte', 'cappuccino', 'espresso', 'milk', 'shake', 'smoothie', 'coke', 'fanta', 'pepsi', 'sprite', 'drink', 'chai'];

    private const BAR_WORDS = ['beer', 'lager', 'whisky', 'whiskey', 'vodka', 'gin', 'wine', 'rum', 'cider', 'tequila', 'brandy', 'nile', 'club', 'bell', 'guinness', 'tusker', 'waragi', 'shot', 'spirit'];

    private const HEADERS = [
        'name' => ['name', 'item', 'product', 'item name', 'product name', 'menu', 'food', 'description'],
        'category' => ['category', 'group', 'section', 'type of food', 'menu category'],
        'price' => ['price', 'sale price', 'selling price', 'amount', 'cost', 'dine in', 'dine in price'],
        'take_away' => ['take away', 'takeaway', 'take away price', 'takeaway price'],
        'kind' => ['kind', 'type', 'drink', 'bar'],
        'code' => ['code', 'sku', 'barcode', 'item code'],
        'cost' => ['buying price', 'buy price', 'purchase price', 'cost price', 'unit cost'],
        'stock' => ['stock', 'current stock', 'in stock', 'opening stock', 'quantity', 'qty', 'pieces'],
    ];

    /**
     * @return array{rows: list<array{name: string, category: string, price: float, take_away: float, kind: string, code: ?string, cost: float, stock: float}>, errors: list<string>}
     */
    public function parse(string $text, bool $retail = false): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $text));
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
        if (! $lines) {
            return ['rows' => [], 'errors' => ['The list is empty.']];
        }
        $sep = $this->separator($lines);
        $cells = array_map(fn ($l) => array_map('trim', $sep === ' - ' ? explode(' - ', $l, 2) : str_getcsv($l, $sep, '"', '')), $lines);

        $map = $this->headerMap($cells[0]);
        $hasHeader = $map !== null;
        if ($hasHeader) {
            array_shift($cells);
        } else {
            $map = $this->guessColumns($cells);
        }
        $col = fn (array $c, string $f) => isset($map[$f]) ? trim((string) ($c[$map[$f]] ?? '')) : '';

        $rows = [];
        $errors = [];
        $currentCategory = '';
        foreach (array_slice($cells, 0, self::MAX_ROWS) as $i => $c) {
            $line = $i + ($hasHeader ? 2 : 1);
            $name = trim($col($c, 'name'), " \t*-•");
            $price = $this->money($col($c, 'price'));
            if ($name !== '' && $price === null && count(array_filter($c, fn ($v) => $v !== '')) === 1) {
                $currentCategory = Str::title(Str::limit($name, 50, ''));   // a heading line such as "DRINKS"

                continue;
            }
            if ($name === '' || $price === null) {
                $errors[] = "Line $line skipped: needs a name and a price.";

                continue;
            }
            $kind = $this->kind($name, $col($c, 'kind'), $col($c, 'category') ?: $currentCategory);
            $category = $col($c, 'category') ?: $currentCategory
                ?: ($retail ? 'General' : null)
                ?: ($kind === 'bar' ? 'Bar' : ($kind === 'beverage' ? 'Drinks' : 'Food'));
            $rows[] = [
                'name' => Str::limit($name, 250, ''),
                'category' => Str::limit($category, 50, ''),
                'price' => $price,
                'take_away' => $this->money($col($c, 'take_away')) ?? $price,
                'kind' => $kind,
                'code' => $col($c, 'code') !== '' ? Str::limit($col($c, 'code'), 50, '') : null,
                'cost' => $this->money($col($c, 'cost')) ?? 0.0,
                'stock' => max(0.0, $this->money($col($c, 'stock')) ?? 0.0),
            ];
        }
        if (count($cells) > self::MAX_ROWS) {
            $errors[] = 'Only the first '.self::MAX_ROWS.' lines were read. Import the rest in a second file.';
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    private function separator(array $lines): string
    {
        $sample = array_slice($lines, 0, 30);
        $share = fn (string $sep) => count(array_filter($sample, fn ($l) => str_contains($l, $sep))) / count($sample);
        // Tabs come from Excel, semicolons from European CSV, " - " from WhatsApp lists. Commas last,
        // because prices such as "5,000" contain them too.
        foreach (["\t", ';', ' - ', ','] as $sep) {
            if ($share($sep) >= 0.5) {
                return $sep;
            }
        }

        return ',';
    }

    private function headerMap(array $first): ?array
    {
        $map = [];
        foreach ($first as $i => $cell) {
            $h = Str::of($cell)->lower()->replaceMatches('/[^a-z ]/', ' ')->squish()->toString();
            foreach (self::HEADERS as $field => $names) {
                if (! isset($map[$field]) && in_array($h, $names, true)) {
                    $map[$field] = $i;
                    break;
                }
            }
        }

        return isset($map['name'], $map['price']) ? $map : null;
    }

    /** No header row: the price is the column that is numeric most often, the name the longest text one. */
    private function guessColumns(array $cells): array
    {
        $numeric = [];
        $textLen = [];
        foreach (array_slice($cells, 0, 50) as $row) {
            foreach ($row as $i => $v) {
                if ($this->money($v) !== null) {
                    $numeric[$i] = ($numeric[$i] ?? 0) + 1;
                } else {
                    $textLen[$i] = ($textLen[$i] ?? 0) + mb_strlen($v);
                }
            }
        }
        arsort($numeric);
        arsort($textLen);
        $price = array_key_first($numeric) ?? 1;
        unset($textLen[$price]);
        $name = array_key_first($textLen) ?? 0;
        $map = ['name' => $name, 'price' => $price];
        $others = array_values(array_diff(array_keys($textLen), [$name]));
        if ($others) {
            $map['category'] = $others[0];
        }

        return $map;
    }

    private function money(string $v): ?float
    {
        $v = trim(preg_replace('/(ugx|kes|tzs|rwf|usd|shs?|\/=|=)/i', '', $v));
        if ($v === '' || ! preg_match('/^-?[\d\s.,]+[kK]?$/', $v)) {
            return null;
        }
        $thousand = str_ends_with(strtolower($v), 'k');
        $v = rtrim($v, 'kK');
        // "5,000" and "5.000" are thousands; "12.50" is a decimal.
        $v = preg_match('/[.,]\d{3}$/', $v) ? preg_replace('/[.,\s]/', '', $v) : str_replace([',', ' '], ['.', ''], $v);
        if (! is_numeric($v) || (float) $v <= 0) {
            return null;
        }

        return round((float) $v * ($thousand ? 1000 : 1), 2);
    }

    private function kind(string $name, string $given, string $category): string
    {
        $text = Str::lower("$given $category $name");
        foreach (self::BAR_WORDS as $w) {
            if (preg_match('/\b'.$w.'/', $text)) {
                return 'bar';
            }
        }
        foreach (self::DRINK_WORDS as $w) {
            if (preg_match('/\b'.$w.'/', $text)) {
                return 'beverage';
            }
        }

        return 'food';
    }
}
