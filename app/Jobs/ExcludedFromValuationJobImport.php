<?php

namespace App\Jobs;

use App\Imports\ExcludedFromValuationImport;
use App\Models\ProductImportFile;
use Excel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Log;

/**
 * Import del file articoli da escludere dalla valorizzazione inventario.
 */
class ExcludedFromValuationJobImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $importedfile;

    public function __construct($import_file_id)
    {
        Log::info('Import Excluded From Valuation Job Created');
        $this->importedfile = ProductImportFile::find($import_file_id);
    }

    public function handle()
    {
        Log::info('Import Excluded From Valuation Job Started');
        $this->importedfile->status = 'Processing';
        $this->importedfile->save();

        $import = new ExcludedFromValuationImport($this->importedfile->id);
        Excel::import($import, storage_path('app/' . $this->importedfile->path));
        $import->finalizeImport();

        $this->importedfile->status = 'Importato';
        $this->importedfile->save();
    }
}
