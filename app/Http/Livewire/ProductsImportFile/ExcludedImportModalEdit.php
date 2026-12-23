<?php

namespace App\Http\Livewire\ProductsImportFile;

use App\Jobs\ExcludedFromValuationJobImport;
use App\Models\ProductImportFile;
use App\Notifications\DefaultMessageNotify;
use Auth;
use DateTime;
use Livewire\Component;
use Livewire\WithFileUploads;
use Notification;
use WireElements\Pro\Concerns\InteractsWithConfirmationModal;
use WireElements\Pro\Components\Modal\Modal;

/**
 * Import dei codici articolo da escludere dalla valorizzazione inventario
 * (es. "Articoli imballaggio non presenti in inventario.xlsx").
 */
class ExcludedImportModalEdit extends Modal
{
    use WithFileUploads;
    use InteractsWithConfirmationModal;

    public $title = 'Import Articoli esclusi da valorizzazione inventario';

    public $file;
    public $file_extension;
    public $path = '';
    public $filename = '';
    public $file_placeolder = 'Carica file excel...';

    protected $rules = [
        'file' => 'required',
        'file_extension' => 'required|in:xlsx,xls',
        'filename' => 'required',
    ];

    public function render()
    {
        return view('livewire.products-import-file.excluded-import-modal-edit');
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function updatedFile()
    {
        $this->file_extension = strtolower($this->file->getClientOriginalExtension());
        $this->filename = $this->file->getClientOriginalName();
        $this->validate();
        $this->file_placeolder = $this->file
            ? $this->file->getClientOriginalName()
            : 'Carica file excel...';
    }

    public function save()
    {
        $validatedData = $this->validate();
        $this->path = $this->file->store('warehouse_import_file');
        $extradata = [
            'status' => 'File Caricato',
            'path' => $this->path,
            'date_upload' => new DateTime(),
            'type' => ProductImportFile::TYPE_EXCLUDED,
            // Questo file non scrive giacenze: il valore resta per completezza.
            'stock_year' => (int) date('Y'),
        ];
        $importFile = ProductImportFile::create(array_merge($validatedData, $extradata));

        ExcludedFromValuationJobImport::dispatch($importFile->id)->onQueue('importFiles');

        Notification::send(Auth::user(), new DefaultMessageNotify(
            $title = 'Import Articoli esclusi',
            $body = 'Avviato processo di Importazione da file ' . $validatedData['filename'],
            $link = '#',
            $level = 'info'
        ));

        $this->close(andEmit: ['refreshDatatable']);
    }
}
