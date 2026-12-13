<?php

namespace App\Http\Livewire\ProductsImportFile;

use App\Jobs\ProductsJobImport;
use App\Jobs\WarehouseJobImport;
use App\Models\ProductImportFile;
use App\Models\WarehouseImportFile;
use App\Notifications\DefaultMessageNotify;
use Auth;
use DateTime;
use Livewire\Component;
use Livewire\WithFileUploads;
use Notification;
use WireElements\Pro\Components\Modal\Modal;
use WireElements\Pro\Concerns\InteractsWithConfirmationModal;

class ImportsModalEdit extends Modal
{
    use WithFileUploads;
    use InteractsWithConfirmationModal;

    public $title = 'Import Prodotti e Stock da XLS';

    public $file;
    public $file_extension;
    public $path = '';
    public $filename = '';
    public $file_placeolder = 'Carica file excel...';

    /**
     * Anno di giacenza su cui importare gli stock.
     */
    public $stock_year;

    protected $rules = [
        'file' => 'required',
        'file_extension' => 'required|in:xlsx,xls',
        'filename' => 'required',
        'stock_year' => 'required|integer|min:2000|max:2100',
    ];

    public function mount()
    {
        $this->stock_year = (int) date('Y');
    }

    public function render()
    {
        return view('livewire.products-import-file.imports-modal-edit');
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function updatedFile()
    {
        // dd($this->file->getClientOriginalName());
        $this->file_extension = strtolower($this->file->getClientOriginalExtension());
        $this->filename = $this->file->getClientOriginalName();
        $this->validate();
        if ($this->file) {
            $this->file_placeolder = $this->file->getClientOriginalName();
        } else {
            $this->file_placeolder = 'Carica file excel...';
        }
    }

    public function save()
    {
        $validatedData = $this->validate();
        $this->path = $this->file->store('warehouse_import_file');
        $extradata = [
            'status' => 'File Caricato',
            'path' => $this->path,
            'date_upload' => new DateTime(),
            'stock_year' => (int) $validatedData['stock_year'],
        ];
        $importFile = ProductImportFile::create(array_merge($validatedData, $extradata));

        //TODO Avvia JOb
        ProductsJobImport::dispatch($importFile->id)->onQueue('importFiles');

        Notification::send(Auth::user(), new DefaultMessageNotify(
            $title = 'Import Prodotti',
            $body = 'Avviato processo di Importazione da file ' . $validatedData['filename']
                . ' - giacenze anno ' . $validatedData['stock_year'],
            $link = '#',
            $level = 'info'
        ));

        $this->close(
            andEmit: [
                'refreshDatatable'
            ]
        );
    }
}
