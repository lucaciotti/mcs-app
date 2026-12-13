<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\ProductStock;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Proforma del file di import prodotti (ProductsImport).
 *
 * Le colonne e l'ordine replicano esattamente quello che legge ProductsImport:
 *   row[1] codice, row[2] descrizione, row[3] um, row[4] giacenza, row[5] costo, row[6] barcode
 * (row[0] = Ubicazione e' ignorata dall'import: il codice e' commentato la' dentro).
 *
 * La giacenza esportata e' quella dell'anno richiesto (default 2026).
 */
class ProductsProformaExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithColumnFormatting
{
    protected int $stockYear;

    public function __construct(int $stockYear = 2026)
    {
        $this->stockYear = $stockYear;
        ini_set('max_execution_time', 0);
    }

    public function query()
    {
        // Subquery invece di leftJoin: una sola riga per prodotto anche se
        // product_stocks avesse piu' righe per lo stesso anno.
        return Product::query()
            ->select('products.*')
            ->addSelect([
                'stock_year' => ProductStock::select('stock')
                    ->whereColumn('product_stocks.product_id', 'products.id')
                    ->where('product_stocks.year', $this->stockYear)
                    ->limit(1),
            ])
            ->orderBy('products.code');
    }

    public function headings(): array
    {
        return [
            'Ubicazione',
            'Codice Articolo',
            'Descrizione',
            'Um1',
            'Giac.fisc.1',
            'Costo un.1',
            'Barcode',
        ];
    }

    public function map($product): array
    {
        return [
            '',                                   // A: Ubicazione (non usata dall'import)
            $product->code,                       // B
            $product->description,                // C
            $product->unit,                       // D
            (float) ($product->stock_year ?? 0),  // E: giacenza anno richiesto
            (float) ($product->cost ?? 0),        // F
            $product->barcode,                    // G
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_NUMBER_00,
            'F' => NumberFormat::FORMAT_NUMBER_00,
            'G' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
