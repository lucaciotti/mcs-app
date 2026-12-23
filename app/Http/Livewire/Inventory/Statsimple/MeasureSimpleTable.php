<?php

namespace App\Http\Livewire\Inventory\Statsimple;

use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Illuminate\Database\Eloquent\Builder;
use App\Models\InventoryMeasurement;
use App\Models\InventorySession;
use App\Models\InventorySimple;
use App\Models\Warehouse;
use App\Models\WarehouseType;
use App\Support\ExportLicense;
use Auth;
use Illuminate\Support\Arr;
use Rappasoft\LaravelLivewireTables\Views\Filters\SelectFilter;
use Rappasoft\LaravelLivewireTables\Views\Filters\TextFilter;
use Session;

class MeasureSimpleTable extends DataTableComponent
{
    protected $model = InventorySimple::class;

    public $invSession_id;

    public function builder(): Builder
    {
        $this->invSession_id = Session::get('inventory.session.id');
        $query = InventorySimple::query()
                ->where('inventory_session_id', $this->invSession_id);
        if(!Auth::user()->hasPermission('tasks-update')){
            $query = $query->where('user_id', auth()->user()->id);
        }
        return $query;
    }

    protected function getListeners()
    {
        return [
            'clearSelected' => 'clearSelected',
        ];
    }

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setAdditionalSelects(['inventory_simples.id as id'])
            ->setPerPage(25)
            ->setPerPageAccepted([25, 50, 75, 100])
            ->setOfflineIndicatorEnabled()
            ->setFilterLayoutSlideDown()
            ->setHideBulkActionsWhenEmptyEnabled()
            ->setTdAttributes(function (Column $column, $row, $columnIndex, $rowIndex) {
                if ($column->getTitle() == '') {
                    return [
                        'default' => false,
                        // 'class' => 'w-5',
                        'style' => 'width:30%;'
                    ];
                }
                if ($column->getTitle() == 'Prodotto') {
                    return [
                        'class' => 'text-bold',
                    ];
                }
                if ($column->getTitle() == "Dt.Modifica") {
                    return [
                        'class' => 'text-bold btn',
                        'onclick' => "Livewire.emit('slide-over.open', 'audits.audits-slide-over', {'ormClass': '" . class_basename(get_class($row)) . "', 'ormId': " . $row->id . "});",
                    ];
                }
                return [];
            });

        $this->setDefaultSort('updated_at', 'desc');
    }

    public function columns(): array
    {
        return [
            Column::make("Id", "id")
                ->sortable(),
            Column::make("Prodotto", "product.code")
                ->sortable()
                ->searchable(),
            Column::make("Descr. Prodotto", "product.description")
                ->sortable()
                ->searchable(),
            Column::make("Magazzino", "warehouse.code")
                ->sortable()
                ->searchable(),
            Column::make("Reparto", "warehouseType.code")
                ->sortable()
                ->searchable(),
            Column::make("Ubicazione", "ubication")
                // ->deselected()
                ->sortable()
                ->searchable(),
            Column::make("U.M.", "product.unit")
                ->sortable(),
            Column::make("Qta Inv.", "qty")
                ->sortable()
                ->searchable(),
            Column::make("Dt.Modifica", "updated_at")
                ->format(
                    fn ($value, $row, Column $column) => '<span class="fa fa-history pr-1"></span>' . $value->format('d-m-Y')
                )->html()
                ->sortable(),
            // Column::make("Caricato da")
            //     ->label(
            //         fn ($row, Column $column) => $this->getAuditCreatedUser($row, $column)
            //     )
            //     ->sortable()
            //     ->searchable(),
            Column::make("Caricato da", 'user.name')
                ->sortable()
                ->searchable(),
        ];
    }

    public function getAuditCreatedUser($row, $column)
    {
        return $row->audits()->first()->user->name;
    }

    public function filters(): array
    {
        $magCollect = Warehouse::enabled()->get()->toArray();
        $magCollectPluck = Arr::pluck($magCollect, 'code', 'id');
        $magList = ['' => 'Tutti'];
        foreach ($magCollectPluck as $key => $value) {
            $magList[$key] = $value;
        }

        $repCollect = WarehouseType::get()->toArray();
        $repCollectPluck = Arr::pluck($repCollect, 'code', 'id');
        $repList = ['' => 'Tutti'];
        foreach ($repCollectPluck as $key => $value) {
            $repList[$key] = $value;
        }
        return [
            SelectFilter::make('Magazzino', 'warehouse_id')
                ->options($magList)
                ->filter(function (Builder $builder, string $value) {
                    $valueFilter = ($value != '') ? intval($value) : 0;
                    if ($valueFilter > 0) {
                        $builder->where('inventory_simples.warehouse_id', $valueFilter);
                    } else {
                        $builder->where('inventory_simples.warehouse_id', '>', $valueFilter);
                    }
                }),

            SelectFilter::make('Reparto', 'warehouse_id')
                ->options($repList)
                ->filter(function (Builder $builder, string $value) {
                    $valueFilter = ($value != '') ? intval($value) : 0;
                    if ($valueFilter > 0) {
                        $builder->where('inventory_simples.warehouse_type_id', $valueFilter);
                    } else {
                        $builder->where('inventory_simples.warehouse_type_id', '>', $valueFilter);
                    }
                }),

            // SelectFilter::make('Valido', 'active')
            //     ->options([
            //         '' => 'Tutti',
            //         'yes' => 'Si',
            //         'no' => 'No',
            //     ])
            //     ->filter(function (Builder $builder, string $value) {
            //         $valueFilter = ($value == 'yes') ? true : (($value == 'no') ? false : null);
            //         $builder->where('active', $valueFilter);
            //     }),

            TextFilter::make('Ubicazione', 'ubication')
                ->config([
                    'placeholder' => 'Cerca Ubicazione',
                ])
                ->filter(function (Builder $builder, string $value) {
                    $builder->where('ubication', 'like', '%' . $value . '%');
                }),
        ];
    }

    public function bulkActions(): array
    {
        $actions = [];
        if (Auth::user()->hasPermission('tasks-update')) {
            // I pulsanti export restano sempre visibili: la licenza viene
            // verificata al momento dell'esportazione, sull'esercizio scelto.
            $actions = [
                'deleteRows' => 'Cancella Sparata',
                'hr1' => '---------------------------',
                'xlsExportTot' => 'Export Xls Totali+Costo',
                'xlsExport' => 'Export Xls Magazzino/Reparto',
                'csvExport' => 'Export Xls GESTIONALE',
                'xlsExportStockInv' => 'Export Xls Prodotti in giacenza (No Inv)',
                'xlsExportExcluded' => 'Export Xls Prodotti esclusi da valorizzazione',
            ];
        }

        return $actions;
    }

    /**
     * Esercizio dell'inventario attualmente selezionato.
     */
    public function exportExerciseYear(): ?int
    {
        if (empty($this->invSession_id)) {
            return null;
        }

        $year = InventorySession::whereKey($this->invSession_id)->value('year');

        return $year !== null ? (int) $year : null;
    }

    /**
     * La licenza copre l'esercizio selezionato?
     */
    public function exportLicenseEnabled(): bool
    {
        return ExportLicense::allows($this->exportExerciseYear());
    }

    /**
     * Blocca l'esportazione e mostra il messaggio di licenza se l'esercizio
     * selezionato non e' coperto dalla licenza.
     */
    private function guardExportLicense(): bool
    {
        $year = $this->exportExerciseYear();

        if (ExportLicense::allows($year)) {
            return true;
        }

        // I pulsanti restano visibili: il messaggio compare solo al tentativo
        // di esportare un esercizio non coperto dalla licenza.
        session()->flash('error', ExportLicense::denialMessage($year));
        $this->redirect(route('inventory_stats_simple'));

        return false;
    }

    public function deleteRows()
    {
        foreach ($this->getSelected() as $id) {
            $tasks = InventorySimple::find($id)->update(['qty' => 0]);
        }
    }

    public function xlsExportTot()
    {
        if (!$this->guardExportLicense()) {
            return null;
        }

        Session::put('invsimple.xlsExport.inv_ids', $this->getSelected());
        return redirect()->route('exportxls_simple_total');
        // $this->emit('modal.open', 'xls-export.xls-export-modal', ['tasks_ids' => $this->getSelected(), 'type_id' => $this->type_id, 'configs' => $this->buildTasksConfig()]);
        // dd($this->getSelected());
    }

    public function xlsExport()
    {
        if (!$this->guardExportLicense()) {
            return null;
        }

        Session::put('invsimple.xlsExport.inv_ids', $this->getSelected());
        return redirect()->route('exportxls_simple');
        // $this->emit('modal.open', 'xls-export.xls-export-modal', ['tasks_ids' => $this->getSelected(), 'type_id' => $this->type_id, 'configs' => $this->buildTasksConfig()]);
        // dd($this->getSelected());
    }

    public function csvExport()
    {
        if (!$this->guardExportLicense()) {
            return null;
        }

        Session::put('invsimple.xlsExport.inv_ids', $this->getSelected());
        return redirect()->route('exportcsv_simple');
        // $this->emit('modal.open', 'xls-export.xls-export-modal', ['tasks_ids' => $this->getSelected(), 'type_id' => $this->type_id, 'configs' => $this->buildTasksConfig()]);
        // dd($this->getSelected());
    }

    public function xlsExportStockInv()
    {
        if (!$this->guardExportLicense()) {
            return null;
        }

        Session::put('invsimple.xlsExport.inv_ids', $this->getSelected());
        return redirect()->route('exportstockinv');
        // $this->emit('modal.open', 'xls-export.xls-export-modal', ['tasks_ids' => $this->getSelected(), 'type_id' => $this->type_id, 'configs' => $this->buildTasksConfig()]);
        // dd($this->getSelected());
    }

    /**
     * Export dei soli prodotti esclusi dalla valorizzazione (es. imballaggi).
     * Non compaiono negli altri export di inventario.
     */
    public function xlsExportExcluded()
    {
        if (!$this->guardExportLicense()) {
            return null;
        }

        Session::put('invsimple.xlsExport.inv_ids', $this->getSelected());
        return redirect()->route('exportxls_simple_excluded');
    }
}
