<?php

namespace App\Http\Livewire\Sys\User;

use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Auth;
use Log;
use Rappasoft\LaravelLivewireTables\Views\Columns\ButtonGroupColumn;
use Rappasoft\LaravelLivewireTables\Views\Columns\LinkColumn;

class UserTable extends DataTableComponent
{
    protected $model = User::class;

    public function configure(): void
    {
        $this->setPrimaryKey('id')->setPerPage(25)
            ->setPerPageAccepted([25, 50, 75, 100])
            ->setTdAttributes(function (Column $column, $row, $columnIndex, $rowIndex) {
                if ($column->getTitle()== "Nome") {
                    return [
                        'class' => 'text-bold btn',
                        'onclick' => "Livewire.emit('modal.open', 'sys.user.user-modal-edit', {'user_id': " . $row->id . "});",
                    ];
                }
                if ($column->getTitle() == '') {
                    return [
                        'default' => false,
                        'style' => 'width:20%;'
                    ];
                }
                if ($column->getTitle() == "Stato") {
                    return [
                        'class' => 'text-center',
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
        return [
            Column::make("#", "id")
                ->sortable(),
            Column::make("Nome", "name")
                ->sortable(),
            Column::make("Email", "email")
                ->sortable(),
            Column::make("Ruolo")
                ->label(
                    fn ($row, Column $column) => $this->getRoleUser($row, $column)
                ),
            // NON usare label() qui: azzera field e la colonna non viene selezionata
            // (stesso bug corretto su products/warehouses).
            Column::make("Stato", "enabled")
                ->format(
                    fn ($value, $row, Column $column) => $value
                        ? '<span class="badge badge-success">Abilitato</span>'
                        : '<span class="badge badge-danger">Disabilitato</span>'
                )->html()
                ->sortable(),
            Column::make("Dt.Modifica", "updated_at")
                ->format(
                    fn ($value, $row, Column $column) => '<span class="fa fa-history pr-1"></span>' . $value->format('d-m-Y')
                )->html()
                ->sortable(),

            ButtonGroupColumn::make('')
                ->buttons([
                    LinkColumn::make('Reset Password')
                        ->title(fn ($row) => '<span class="fa fa-key pr-1"></span>Reset Password')
                        ->location(fn ($row) => 'resetPassword/'.$row->id)
                        ->attributes(function ($row) {
                            return [
                                'class' => 'btn btn-success btn-xs mr-2 ',
                                // 'onclick' => "Livewire.emit('modal.open', 'plan-type.plan-type-modal-edit', {'id': " . $row->id . "});"
                            ];
                        }),
                    LinkColumn::make('Act Like')
                        ->title(fn ($row) => '<span class="fa fa-ghost pr-1"></span>Act As')
                        ->location(fn ($row) => 'actLike/' . $row->id )
                        ->attributes(function ($row) {
                            return [
                                'class' => 'btn btn-warning btn-xs mr-2 text-bold',
                                'style' => 'opacity: 75%'
                            ];
                        }),
                ]),
        ];
    }

    public function getRoleUser($row, $column)
    {
        return $row->roles->first()->display_name ?? '';
    }

    /**
     * Solo un admin puo' abilitare / disabilitare utenti.
     */
    private function canManage(): bool
    {
        return Auth::check() && Auth::user()->hasRole('admin');
    }

    public function bulkActions(): array
    {
        if (!$this->canManage()) {
            return [];
        }

        return [
            'enableRows' => 'Abilita selezionati',
            'disableRows' => 'Disabilita selezionati',
        ];
    }

    public function enableRows(): void
    {
        $this->setEnabled(true);
    }

    public function disableRows(): void
    {
        $this->setEnabled(false);
    }

    private function setEnabled(bool $enabled): void
    {
        if (!$this->canManage()) {
            return;
        }

        $ids = $this->getSelected();
        if (empty($ids)) {
            return;
        }

        // Un admin non puo' disabilitare se stesso.
        if (!$enabled) {
            $ids = array_values(array_diff($ids, [(string) Auth::user()->id]));
            if (empty($ids)) {
                $this->clearSelected();
                return;
            }
        }

        User::whereIn('id', $ids)->update(['enabled' => $enabled]);
        Log::info('Utenti ' . ($enabled ? 'abilitati' : 'disabilitati') . ': ' . implode(',', $ids) . ' da ' . Auth::user()->name);

        $this->clearSelected();
        $this->emit('refreshDatatable');
    }
}
