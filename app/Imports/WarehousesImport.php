<?php

namespace App\Imports;

use App\Models\Ubication;
use App\Models\Warehouse;
use App\Models\User;
use App\Models\WarehouseImportFile;
use App\Notifications\DefaultMessageNotify;
use Auth;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Log;
use Maatwebsite\Excel\Concerns\RemembersChunkOffset;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Notification;
use Str;

class WarehousesImport implements ToCollection, WithStartRow, SkipsEmptyRows, WithCalculatedFormulas, WithMultipleSheets, SkipsOnError, WithColumnLimit
{
    protected $importedfile;
    protected $rowNum = 1;
    protected $rules = [];

    /**
     * Codici magazzino trovati nel file Excel (accumulati tra i chunk).
     */
    protected array $seenWarehouseCodes = [];

    public function __construct($id)
    {
        $this->importedfile = WarehouseImportFile::find($id);
    }

    public function collection(Collection $rows)
    {
        foreach ($rows as $row) {
            $codMag = $row[0];
            $descrMag = $row[1];
            $codUbi = $row[2];
            $descrUbi = $row[3];
            $warehouse = Warehouse::where('code', $codMag)->first();
            if (!$warehouse) {
                $warehouse = Warehouse::create([
                    'code' => $codMag,
                    'description' => $descrMag,
                    'enabled' => true
                ]);
            } else if (!$warehouse->enabled) {
                $warehouse->enabled = true;
                $warehouse->save();
            }
            if (!empty($codMag)) {
                $this->seenWarehouseCodes[] = $codMag;
            }
            if (!Ubication::where('code', $codUbi)->exists()) {
                Ubication::create([
                    'code' => $codUbi,
                    'description' => $descrUbi,
                    'warehouse_id' => $warehouse->id
                ]);
            }
        }
    }
    /**
     * Da chiamare al termine di Excel::import().
     * Disabilita tutti i magazzini NON presenti nel file Excel; quelli presenti
     * sono già stati riabilitati in collection().
     *
     * Nota: WarehousesImport non implementa ShouldQueue, quindi collection() gira
     * in-process sullo stesso oggetto e $seenWarehouseCodes è popolato qui.
     */
    public function finalizeImport(): void
    {
        try {
            if (!empty($this->seenWarehouseCodes)) {
                Warehouse::whereNotIn('code', $this->seenWarehouseCodes)
                    ->update(['enabled' => false]);
            }
            $this->notifyResult(
                'Import Magazzini completato',
                'Magazzini aggiornati. I magazzini non presenti nel file Excel sono stati disabilitati.',
                'info'
            );
        } catch (\Throwable $th) {
            report($th);
            $this->notifyResult('Import Magazzini - errore', 'Errore: [' . $th->getMessage() . ']', 'error');
        }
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
        #INVIO NOTIFICA
        $notifyUsers = User::whereHas('roles', fn ($query) => $query->where('name', 'admin'))->orWhere('id', $this->importedfile->userCreated()->id)->get();
        foreach ($notifyUsers as $user) {
            Notification::send(
                $user,
                new DefaultMessageNotify(
                    $title = 'File di Import - [' . $this->importedfile->filename . ']!',
                    $body = 'Errore: [' . $th->getMessage() . ']',
                    $link = '#',
                    $level = 'error'
                )
            );
        }
    }

    public function rules(): array
    {
        return $this->rules;
    }

    public function sheets(): array
    {
        return [
            0 => $this
        ];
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
        return 'AZ';
    }
}
