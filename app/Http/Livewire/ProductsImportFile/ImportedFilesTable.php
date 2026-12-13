<?php

namespace App\Http\Livewire\ProductsImportFile;

use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\ProductImportFile;

class ImportedFilesTable extends DataTableComponent
{
    protected $model = ProductImportFile::class;

    public function configure(): void
    {
        $this->setPrimaryKey('id');
    }

    public function columns(): array
    {
        return [
            Column::make("Id", "id")
                ->sortable(),
            Column::make("File", "filename")
                ->sortable()
                ->searchable(),
            Column::make("Anno Giac.", "stock_year")
                ->sortable(),
            Column::make("Stato", "status")
                ->sortable(),
            Column::make("Created at", "created_at")
                ->sortable(),
            Column::make("Updated at", "updated_at")
                ->sortable(),
        ];
    }
}
