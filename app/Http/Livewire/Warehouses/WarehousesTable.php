<?php

namespace App\Http\Livewire\Warehouses;

use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Warehouse;
use Auth;
use Laratrust;
use Log;
use Rappasoft\LaravelLivewireTables\Views\Columns\ButtonGroupColumn;
use Rappasoft\LaravelLivewireTables\Views\Columns\LinkColumn;

class WarehousesTable extends DataTableComponent
{
    protected $model = Warehouse::class;

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setAdditionalSelects(['warehouses.id as id'])
            ->setPerPage(25)
            ->setPerPageAccepted([25, 50, 75, 100])
            ->setTdAttributes(function (Column $column, $row, $columnIndex, $rowIndex) {
                if ($column->getTitle() == '') {
                    return [
                        'default' => false,
                        // 'class' => 'w-5',
                        'style' => 'width:30%;'
                    ];
                }
                if ($column->getTitle() == 'Codice') {
                    return [
                        'class' => 'text-bold btn',
                        // 'onclick' => "Livewire.emit('modal.open', 'warehouses.ubications.planned-task-modal-edit', {'id': " . $row->id . "});",
                        // 'onclick' => "window.location.href='/warehouses/".$row->id."/ubications';",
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
    }

    public function columns(): array
    {
        $actionColumns = [];
        if (Laratrust::isAbleTo('config-update')) {
            array_push(
                $actionColumns,
                LinkColumn::make('Reparti')
                    ->title(fn($row) => '<span class="fa fa-edit pr-1"></span>Reparti')
                    ->location(fn($row) => '#')
                    ->attributes(function ($row) {
                        return [
                            'class' => 'btn btn-info btn-xs mr-2 ',
                            // 'onclick' => "Livewire.emit('modal.open', 'warehouses.warehouse-modal-edit', {'id': " . $row->id . "});"
                            'onclick' => "window.location.href='/warehouses/".$row->id."/types';",
                        ];
                    }),
                LinkColumn::make('Ubicazioni')
                    ->title(fn($row) => '<span class="fa fa-edit pr-1"></span>Ubicazioni')
                    ->location(fn($row) => '#')
                    ->attributes(function ($row) {
                        return [
                            'class' => 'btn btn-primary btn-xs mr-2 ',
                            // 'onclick' => "Livewire.emit('modal.open', 'warehouses.warehouse-modal-edit', {'id': " . $row->id . "});"
                            'onclick' => "window.location.href='/warehouses/".$row->id."/ubications';",
                        ];
                    }),
                LinkColumn::make('Modifica')
                ->title(fn ($row) => '<span class="fa fa-edit pr-1"></span>Modifica')
                ->location(fn ($row) => '#')
                    ->attributes(function ($row) {
                        return [
                            'class' => 'btn btn-default btn-xs mr-2 ',
                            'onclick' => "Livewire.emit('modal.open', 'warehouses.warehouse-modal-edit', {'id': " . $row->id . "});"
                        ];
                    }),
            );
        }

        $columns = [
            // Column::make("#", "id")
            //     ->sortable(),
            Column::make("Codice", "code")
                ->sortable()
                ->searchable(),
            Column::make("Descrizione", "description")
            ->sortable()
                ->searchable(),
            // NB: ->label() azzera from/field, quindi la colonna non finisce nella SELECT
            // e $row->enabled sarebbe sempre null. ->format() mantiene il campo selezionato.
            Column::make("Stato", "enabled")
                ->format(
                    fn($value, $row, Column $column) => $value
                        ? '<span class="badge badge-success">Abilitato</span>'
                        : '<span class="badge badge-danger">Disabilitato</span>'
                )
                ->html()
                ->sortable(),
            Column::make("Dt.Modifica", "updated_at")
            ->format(
                fn ($value, $row, Column $column) => '<span class="fa fa-history pr-1"></span>' . $value->format('d-m-Y')
            )->html()
                ->sortable(),
            ButtonGroupColumn::make('')
                ->buttons($actionColumns),

            // Column::make("Updated at", "updated_at")
            //     ->sortable(),
        ];
        return $columns;
    }

    public function bulkActions(): array
    {
        $actions = [];
        if ($this->canManage()) {
            $actions = [
                'enableRows' => 'Abilita selezionati',
                'disableRows' => 'Disabilita selezionati',
            ];
        }

        return $actions;
    }

    private function canManage(): bool
    {
        $user = Auth::user();
        return $user && ($user->hasRole('admin') || $user->hasRole('manager'));
    }

    public function enableRows(): void
    {
        if (!$this->canManage()) {
            return;
        }
        Warehouse::whereIn('id', $this->getSelected())->update(['enabled' => true]);
        Log::info('Warehouses bulk enabled', ['ids' => $this->getSelected(), 'by' => Auth::id()]);
        $this->clearSelected();
        $this->emit('refreshDatatable');
    }

    public function disableRows(): void
    {
        if (!$this->canManage()) {
            return;
        }
        Warehouse::whereIn('id', $this->getSelected())->update(['enabled' => false]);
        Log::info('Warehouses bulk disabled', ['ids' => $this->getSelected(), 'by' => Auth::id()]);
        $this->clearSelected();
        $this->emit('refreshDatatable');
    }
}
