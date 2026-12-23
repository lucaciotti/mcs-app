<?php

namespace App\Http\Livewire\Products;

use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Product;
use Auth;
use Illuminate\Support\Facades\Session;
use Log;

class ProductsTable extends DataTableComponent
{
    protected $model = Product::class;
    public $stock_year;
    public $order_by_stock;

    public function builder(): Builder
    {
        $this->stock_year = (int) Session::get('products.stock.year');
        $this->order_by_stock = Session::get('products.stock.order_by_stock');
        if($this->order_by_stock){
            return Product::query()
                ->leftJoin('product_stocks', function ($join) {
                    $join->on('products.id', '=', 'product_stocks.product_id');
                    $join->where('product_stocks.year', '=', intval($this->stock_year));
                    // $join->on('product_stocks.year', '=', intval($this->stock_year));
                })->orderBy('product_stocks.stock', 'desc');
        } else {
            return Product::query();
        }
    }

    // public function mount()
    // {
    //     // $this->stock_year = (int) Session::get('products.stock.year') ?? 2024;
    //     // dd($this->stock_year);
    //     // $this->stock_year = 202;
    // }

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setAdditionalSelects(['products.id as id'])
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
    }

    public function columns(): array
    {
        return [
            Column::make("Codice", "code")
                ->searchable()
                ->sortable(),
            Column::make("Descrizione", "description")
            ->searchable()
                ->sortable(),
            Column::make("UM", "unit")
                ->searchable()
                ->sortable(),
            Column::make("Costo", "cost")
                ->searchable()
                ->sortable(),
            Column::make("Giacenza")
                ->label(
                    fn($row, Column $column) => $this->getStock($row)
                )
                ->searchable(),
            Column::make("Barcode", "barcode")
            ->searchable()
                ->sortable(),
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
            // Valore booleano: ->format() mantiene il campo nella SELECT.
            Column::make("Valorizzazione", "exclude_inventory_valuation")
                ->format(
                    fn($value, $row, Column $column) => $value
                        ? '<span class="badge badge-warning">Escluso</span>'
                        : '<span class="badge badge-secondary">Incluso</span>'
                )
                ->html()
                ->sortable(),
            Column::make("Dt.Modifica", "updated_at")
                ->format(
                    fn ($value, $row, Column $column) => '<span class="fa fa-history pr-1"></span>' . $value->format('d-m-Y')
                )->html()
                ->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('Stato')
                ->options([
                    '' => 'Tutti',
                    'yes' => 'Solo abilitati',
                    'no' => 'Solo disabilitati',
                ])
                ->filter(function (Builder $builder, string $value) {
                    if ($value === 'yes') {
                        $builder->where('products.enabled', true);
                    } elseif ($value === 'no') {
                        $builder->where('products.enabled', false);
                    }
                }),
            SelectFilter::make('Valorizzazione')
                ->options([
                    '' => 'Tutti',
                    'included' => 'Solo inclusi',
                    'excluded' => 'Solo esclusi',
                ])
                ->filter(function (Builder $builder, string $value) {
                    if ($value === 'included') {
                        $builder->where('products.exclude_inventory_valuation', false);
                    } elseif ($value === 'excluded') {
                        $builder->where('products.exclude_inventory_valuation', true);
                    }
                }),
        ];
    }

    public function bulkActions(): array
    {
        $actions = [];
        if ($this->canManage()) {
            $actions = [
                'enableRows' => 'Abilita selezionati',
                'disableRows' => 'Disabilita selezionati',
                'excludeValuationRows' => 'Escludi da valorizzazione',
                'includeValuationRows' => 'Includi in valorizzazione',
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
        Product::whereIn('id', $this->getSelected())->update(['enabled' => true]);
        Log::info('Products bulk enabled', ['ids' => $this->getSelected(), 'by' => Auth::id()]);
        $this->clearSelected();
        $this->emit('refreshDatatable');
    }

    public function disableRows(): void
    {
        if (!$this->canManage()) {
            return;
        }
        Product::whereIn('id', $this->getSelected())->update(['enabled' => false]);
        Log::info('Products bulk disabled', ['ids' => $this->getSelected(), 'by' => Auth::id()]);
        $this->clearSelected();
        $this->emit('refreshDatatable');
    }

    public function excludeValuationRows(): void
    {
        if (!$this->canManage()) {
            return;
        }
        Product::whereIn('id', $this->getSelected())->update(['exclude_inventory_valuation' => true]);
        Log::info('Products bulk excluded from valuation', ['ids' => $this->getSelected(), 'by' => Auth::id()]);
        $this->clearSelected();
        $this->emit('refreshDatatable');
    }

    public function includeValuationRows(): void
    {
        if (!$this->canManage()) {
            return;
        }
        Product::whereIn('id', $this->getSelected())->update(['exclude_inventory_valuation' => false]);
        Log::info('Products bulk included in valuation', ['ids' => $this->getSelected(), 'by' => Auth::id()]);
        $this->clearSelected();
        $this->emit('refreshDatatable');
    }

    public function getStock($row)
    {
        // dd($row);
        $this->stock_year = (int) Session::get('products.stock.year') ?? 2024;
        return $row->stocks()->where('year', $this->stock_year)->first()->stock ?? 0;
    }
}
