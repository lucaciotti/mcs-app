<?php

namespace App\Imports;

use App\Models\Product;
use App\Models\ProductImportFile;
use App\Models\User;
use App\Notifications\DefaultMessageNotify;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Notification;
use Str;

/**
 * Import dei codici articolo da escludere dalla valorizzazione inventario
 * (es. "Articoli imballaggio non presenti in inventario.xlsx").
 *
 * Il file ha due colonne: A = COD. ARTICOLO, B = DESCRIZIONE.
 *
 * A differenza di ProductsImport questo import NON tocca abilitazione,
 * descrizioni o giacenze: imposta solo `exclude_inventory_valuation`.
 * I prodotti con il flag acceso restano inventariabili anche da disabilitati
 * e finiscono solo nell'export dedicato.
 */
class ExcludedFromValuationImport implements ToCollection, WithStartRow, WithChunkReading, SkipsEmptyRows, WithCalculatedFormulas, WithMultipleSheets, SkipsOnError, WithColumnLimit
{
    protected $importedfile;

    /**
     * Codici trovati nel file (accumulati tra i chunk).
     */
    protected array $seenCodes = [];

    /**
     * Codici del file che non corrispondono a nessun prodotto.
     */
    protected array $unknownCodes = [];

    public function __construct($id)
    {
        $this->importedfile = ProductImportFile::find($id);
    }

    public function collection(Collection $rows)
    {
        foreach ($rows as $row) {
            $code = trim((string) ($row[0] ?? ''));
            if ($code === '') {
                continue;
            }

            $this->seenCodes[] = $code;

            try {
                $product = Product::where('code', $code)->first();
                if (!$product) {
                    $this->unknownCodes[] = $code;
                    continue;
                }

                if (!$product->exclude_inventory_valuation) {
                    $product->exclude_inventory_valuation = true;
                    $product->save();
                }
            } catch (\Throwable $th) {
                report($th);
            }
        }
    }

    /**
     * Da chiamare al termine di Excel::import().
     *
     * Tutti i prodotti sono a `false`, tranne quelli presenti nel file.
     * Se il file non contiene nessun codice non si azzera nulla: un file
     * vuoto o illeggibile non deve svuotare la lista.
     */
    public function finalizeImport(): void
    {
        try {
            if (empty($this->seenCodes)) {
                $this->notifyResult(
                    'Import Articoli esclusi - nessun codice',
                    'Il file non contiene codici articolo validi: nessun prodotto è stato modificato.',
                    'error'
                );

                return;
            }

            Product::whereNotIn('code', $this->seenCodes)
                ->where('exclude_inventory_valuation', true)
                ->update(['exclude_inventory_valuation' => false]);

            Product::whereIn('code', $this->seenCodes)
                ->update(['exclude_inventory_valuation' => true]);

            $this->notifyResult(
                'Import Articoli esclusi da valorizzazione completato',
                $this->message(),
                empty($this->unknownCodes) ? 'info' : 'warning'
            );
        } catch (\Throwable $th) {
            report($th);
            $this->notifyResult('Import Articoli esclusi - errore', 'Errore: [' . $th->getMessage() . ']', 'error');
        }
    }

    private function message(): string
    {
        $body = count($this->seenCodes) . ' codici letti dal file. ';
        $body .= 'Questi prodotti sono ora esclusi dalla valorizzazione inventario; tutti gli altri sono stati riportati a "inclusi".';

        if (!empty($this->unknownCodes)) {
            $body .= ' Codici non trovati a sistema (' . count($this->unknownCodes) . '): '
                . Str::limit(implode(', ', $this->unknownCodes), 900);
        }

        return $body;
    }

    private function notifyResult(string $title, string $body, string $level): void
    {
        try {
            $userId = optional($this->importedfile->userCreated())->id;
            $notifyUsers = User::whereHas('roles', fn ($query) => $query->where('name', 'admin'))
                ->orWhere('id', $userId)
                ->get();
            foreach ($notifyUsers as $user) {
                Notification::send($user, new DefaultMessageNotify($title, $body, '#', $level));
            }
        } catch (\Throwable $th) {
            report($th);
        }
    }

    public function onError(\Throwable $th)
    {
        report($th);
        $this->notifyResult(
            'File di Import - [' . $this->importedfile->filename . ']!',
            'Errore: [' . $th->getMessage() . ']',
            'error'
        );
    }

    public function sheets(): array
    {
        return [
            0 => $this,
        ];
    }

    public function batchSize(): int
    {
        return 500;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function startRow(): int
    {
        return 2;
    }

    public function endColumn(): string
    {
        return 'C';
    }
}
