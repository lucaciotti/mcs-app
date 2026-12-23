<?php

namespace App\Exports;

use App\Models\InventorySession;
use App\Models\InventorySimple;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export dedicato ai prodotti con `exclude_inventory_valuation = true`
 * (es. imballaggi): si inventariano, ma non entrano nella valorizzazione.
 *
 * Gli altri export di inventario li escludono; questi prodotti compaiono
 * solo qui.
 */
class InventorySimpleExcludedExport implements FromArray, WithMapping, WithHeadings, ShouldAutoSize, WithStyles, WithColumnFormatting
{
    protected $invIds;

    /**
     * Esercizio dell'inventario selezionato, per leggere la giacenza giusta.
     */
    protected ?int $stockYear;

    public function __construct($invIds)
    {
        $this->invIds = $invIds;
        $this->stockYear = $this->resolveStockYear();
        ini_set('max_execution_time', 0);
    }

    private function resolveStockYear(): ?int
    {
        $sessionId = InventorySimple::whereIn('id', (array) $this->invIds)
            ->value('inventory_session_id');

        if (!$sessionId) {
            return null;
        }

        $year = InventorySession::whereKey($sessionId)->value('year');

        return $year !== null ? (int) $year : null;
    }

    public function array(): array
    {
        $rows = [];

        // Una riga per prodotto: le righe di inventario si ripetono per
        // magazzino/reparto, qui interessa il totale inventariato.
        $totali = InventorySimple::whereIn('id', (array) $this->invIds)
            ->whereHas('product', fn ($q) => $q->excludedFromValuation())
            ->selectRaw('product_id, SUM(qty) as qta_inv')
            ->groupBy('product_id')
            ->having('qta_inv', '>', 0)
            ->with('product')
            ->get();

        foreach ($totali as $totale) {
            $product = $totale->product;
            if (!$product) {
                continue;
            }

            $qtaInv = (float) $totale->qta_inv;

            $giac = $this->stockYear === null
                ? 0
                : ($product->stocks()->where('year', $this->stockYear)->first()->stock ?? 0);

            $rows[] = [
                $product->code,
                $product->description,
                $product->unit,
                $qtaInv,
                $giac,
                $qtaInv - $giac,
                $product->cost,
            ];
        }

        return $rows;
    }

    public function headings(): array
    {
        return [
            'Cod.Prodotto',
            'Descr.Prodotto',
            'UM',
            'Qta Inv',
            'Giac. Prec.',
            'Delta Inv-Giac',
            'Costo',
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
            'A' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_NUMBER_00,
            'E' => NumberFormat::FORMAT_NUMBER_00,
            'F' => NumberFormat::FORMAT_NUMBER_00,
            'G' => NumberFormat::FORMAT_CURRENCY_EUR,
        ];
    }

    public function map($row): array
    {
        return [
            strval($row[0]),
            $row[1],
            $row[2],
            $row[3],
            $row[4],
            $row[5],
            $row[6],
        ];
    }
}
