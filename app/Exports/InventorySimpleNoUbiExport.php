<?php

namespace App\Exports;

use App\Models\InventorySimple;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class InventorySimpleNoUbiExport implements FromArray, WithMapping, WithHeadings, ShouldAutoSize, WithStyles, WithColumnFormatting, WithCustomCsvSettings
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
        $aUbi = [];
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
            $cost = $row->product->cost;
            $giac = $row->product->stocks()->where('year', 2025)->first()->stock ?? 0;
            if(!in_array($idProd, $aProducts)){
                $totQta = InventorySimple::whereIn('id', $this->invIds)->where('product_id', $idProd)->sum('qty');
                if($totQta>0){
                    array_push($rows, [$codProd, $descr, $um, $totQta, $giac, $cost]);
                    array_push($aProducts, $idProd);
                }
            }
        }
        return $rows;
    }

    public function headings(): array
    {
        $head = ['Cod.Prodotto', 'Descr.Prodotto', 'UM', 'Qta Inv'];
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
            // 'A' => NumberFormat::FORMAT_NUMBER,
            // 'A' => NumberFormat::FORMAT_TEXT,
            'A' => NumberFormat::FORMAT_GENERAL,
            'D' => NumberFormat::FORMAT_NUMBER_00,
            // 'E' => NumberFormat::FORMAT_NUMBER_00,
            // 'F' => NumberFormat::FORMAT_CURRENCY_EUR,
        ];
    }


    public function map($row): array
    {
        $body = [strval($row[0]), $row[1], $row[2], $row[3]];
        return $body;
    }

    public function getCsvSettings(): array
    {
        return [
            // 'delimiter' => "\t"
            // 'input_encoding' => 'ISO-8859-1'
            'delimiter' => ";"
        ];
    }
}
