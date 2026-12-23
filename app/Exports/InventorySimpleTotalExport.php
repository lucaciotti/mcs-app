<?php

namespace App\Exports;

use App\Models\InventorySimple;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class InventorySimpleTotalExport implements FromArray, WithMapping, WithHeadings, ShouldAutoSize, WithStyles, WithColumnFormatting
{
    protected $invIds;

    public function __construct($invIds)
    {
        $this->invIds = $invIds;
        ini_set('max_execution_time', 0);
    }

    public function array(): array
    {
        $rows = [];
        $aProducts = [];
        $aRefs = [];
        $allRows = InventorySimple::whereIn('id', $this->invIds)
            ->with('product')
            // I prodotti esclusi dalla valorizzazione non entrano nell'export:
            // hanno un export dedicato.
            ->whereHas('product', fn ($q) => $q->includedInValuation())
            ->get();
        foreach ($allRows as $row) {
            $idProd = $row->product_id;
            $codProd = $row->product->code;
            $descr = $row->product->description;
            $um = $row->product->unit;
            $warehouse_id = $row->warehouse_id;
            $mag = $row->warehouse->code;
            $warehouse_type_id = $row->warehouse_type_id;
            $reparto = $row->warehouseType->code;
            $refRow = $codProd;
            $cost = $row->product->cost;
            $giac = $row->product->stocks()->where('year', 2025)->first()->stock ?? 0;
            if(!in_array($idProd, $aProducts)){
                $totQta = InventorySimple::whereIn('id', $this->invIds)->where('product_id', $idProd)->sum('qty');
                $deltaQta = $totQta-$giac;
                $costInv = $totQta*$cost;
                $costDelta = $deltaQta * $cost;
                if($totQta>0){
                    array_push($rows, [$codProd, $descr, $um, $totQta, $giac, $cost, $deltaQta, $costInv, $costDelta]);
                    array_push($aProducts, $idProd);
                    array_push($aRefs, $refRow);
                }
            } else {
                if(!in_array($refRow, $aRefs)) {
                    $totQta = InventorySimple::whereIn('id', $this->invIds)->where('product_id', $idProd)->sum('qty');
                    $deltaQta = $totQta - $giac;
                    $costInv = $totQta * $cost;
                    $costDelta = $deltaQta * $cost;
                    if ($totQta > 0) {
                        array_push($rows, [$codProd, $descr, $um, $totQta, $giac, $cost, $deltaQta, $costInv, $costDelta]);
                        array_push($aRefs, $refRow);                    
                    }
                }
            }
        }
        return $rows;
    }

    public function headings(): array
    {
        $head = ['Cod.Prodotto', 'Descr.Prodotto', 'UM', 'Qta Inv', 'Giac. Prec.', 'Costo', 'Delta Inv-Giac', 'Costo Inv.', 'Costo Delta'];
        return $head;
    }

    public function styles(Worksheet $sheet)
    {
        return [
            // Style the first row as bold text.
            1    => ['font' => ['bold' => true]],

            // // Styling a specific cell by coordinate.
            // 'B2' => ['font' => ['italic' => true]],

            // // Styling an entire column.
            // 'C'  => ['font' => ['size' => 16]],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_NUMBER_00,
            'E' => NumberFormat::FORMAT_NUMBER_00,
            'F' => NumberFormat::FORMAT_CURRENCY_EUR,
            'G' => NumberFormat::FORMAT_NUMBER_00,
            'H' => NumberFormat::FORMAT_CURRENCY_EUR,
            'I' => NumberFormat::FORMAT_CURRENCY_EUR,
        ];
    }


    public function map($row): array
    {
        $body = [strval($row[0]), $row[1], $row[2] ?? '', $row[3], $row[4], $row[5], $row[6], $row[7], $row[8]];
        return $body;
    }
}
