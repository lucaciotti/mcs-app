<?php

namespace App\Http\Livewire\Inventory\Statsimpledetailed;

use App\Models\InventorySimple;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\PlannedTask;
use App\Models\PlanTypeAttribute;
use DateInterval;
use DatePeriod;
use DateTime;
use DatetimeHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laratrust;
use Rappasoft\LaravelLivewireTables\Views\Columns\BooleanColumn;
use Rappasoft\LaravelLivewireTables\Views\Filters\DateFilter;
use Rappasoft\LaravelLivewireTables\Views\Filters\SelectFilter;
use Rappasoft\LaravelLivewireTables\Views\Filters\TextFilter;
use Session;

use function PHPUnit\Framework\isInstanceOf;

class StatSimpleDetailedTable extends DataTableComponent
{
    protected $model = InventorySimple::class;

    public $invSession_id;
    public $stock_year;
    public $order;
    public $perc_delta;

    protected function getListeners()
    {
        return [
            'clearSelected' => 'clearSelected',
        ];
    }

    public function mount()
    {
        // $this->setFilter('date_prod_from', date('Y-m-d', strtotime('-' . date('w') . ' days')));

    }
    
    public function builder(): Builder
    {
        $this->invSession_id = Session::get('inventory.session.id');
        $this->stock_year = intval(Session::get('products.stock.year'));
        $this->order = Session::get('inventory.stat.order');
        $this->perc_delta = Session::get('inventory.stat.perc_delta') ?? 1;
        // return InventorySimple::query()
        //     ->where('inventory_session_id', $this->invSession_id);

        
        $query =  InventorySimple::query()->selectRaw('MAX(id) as id')->select('inventory_simples.product_id');
        $query = $query->selectRaw('MAX(products.code) as product_code');
        $query = $query->selectRaw('MAX(products.description) as product_description');
        $query = $query->selectRaw('MAX(products.cost) as product_cost');
        $query = $query->selectRaw('MAX(products.unit) as product_unit');
        $query = $query->selectRaw('SUM(qty) as qta_inv');
        $query = $query->selectRaw('IF(MAX(product_stocks.stock)>0, MAX(product_stocks.stock),0) as qta_giac');
        $query = $query->selectRaw('SUM(qty)-IF(MAX(product_stocks.stock)>0, MAX(product_stocks.stock),0) as delta');
        $query = $query->selectRaw('SUM(qty)*MAX(products.cost) as cost_inv');
        $query = $query->selectRaw('(SUM(qty)-IF(MAX(product_stocks.stock)>0, MAX(product_stocks.stock),0))*MAX(products.cost) as cost_delta');
        $query = $query->leftJoin('product_stocks', function ($join) {
            $join->on('product_stocks.product_id', '=', 'inventory_simples.product_id');
            $join->where('product_stocks.year', '=', $this->stock_year);
        });
        $query = $query->leftJoin('products', function ($join) {
            $join->on('products.id', '=', 'inventory_simples.product_id');
        });
        // $query = $query->selectRaw('SUM(qty) as qty_inv');
        $query = $query->where('inventory_session_id', $this->invSession_id)->groupBy('product_id');
        if($this->order=='product_id'){
            $query = $query->orderBy($this->order);
        } else {
            $query = $query->orderBy($this->order, 'desc');
        }
        // $query = $query->orderBy('product_id');
        // dd($query->get());
        return $query;
    }

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            // ->setDebugEnabled()
            ->setPerPageAccepted([25, 50, 75, 100])
            ->setPerPage(25)
            ->setSecondaryHeaderEnabled()
            ->setOfflineIndicatorEnabled()
            ->setFilterLayoutSlideDown()
            ->setHideBulkActionsWhenEmptyEnabled()
            // ->setTrAttributes(function ($row, $index) {
            //     if ($row->delta == 'delta') {
            //         return [
            //             'class' => 'text-bold',
            //             'style' => 'background-color: lightgrey;',
            //         ];
            //     }

            //     return [];
            // })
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
                if ($column->getTitle() == 'Qta Delta') {
                    if(abs($row['delta']) > ($row['qta_giac']*($this->perc_delta/100))){
                        return [
                            'class' => 'bg-warning',
                        ];
                    }
                }
                return [];
            });
    }


    public function columns(): array
    {
        return [
            // Column::make("Prodotto", "product.code")
            //     ->searchable(),
            // Column::make("Descr. Prodotto", "product.description")
            //     ->searchable(),
            // Column::make("Costo Prodotto", "product.cost")
            //     ->searchable(),
            // Column::make("U.M.", "product.unit")
            //     ->searchable(),
            Column::make("Prodotto")
                ->label(
                    fn ($row, Column $column) =>  $row['product_code']
                )->html()
                ->searchable(
                    fn (Builder $query, string $search) => $query->orWhere('products.code', 'like', '%' . $search . '%')
                ),
            Column::make("Descr. Prodotto")
                ->label(
                    fn ($row, Column $column) =>  $row['product_description']
                )->html()
                ->searchable(
                    fn (Builder $query, string $search) => $query->orWhere('products.description', 'like', '%' . $search . '%')
                ),
            Column::make("Costo Prodotto")
                ->label(
                    fn ($row, Column $column) =>  $row['product_cost']
                )->html(),
            Column::make("U.M.")
                ->label(
                    fn ($row, Column $column) =>  $row['product_unit']
                )->html(),
            Column::make("Qta Inv.")
                ->label(
                    fn ($row, Column $column) =>  $row['qta_inv']
                )->html(),
            Column::make("Qta Giac.")
                ->label(
                    fn ($row, Column $column) =>  $row['qta_giac'] ?? 0
                )->html(),
            Column::make("Qta Delta")
                ->label(
                    fn ($row, Column $column) =>  $row['delta'] ?? 0
                )->html(),
            Column::make("Costo Qta Inv.")
                ->label(
                    fn ($row, Column $column) =>  money($row['cost_inv'] ?? 0)
                )->html(),
            Column::make("Costo Qta Delta")
                ->label(
                    fn ($row, Column $column) =>  money($row['cost_delta'] ?? 0)
                )->html(),
        ];
        // $columns = [];
        // array_push(
        //     $columns,
        //     Column::make("Prodotto", 'product.code')
        //         ->label(
        //             fn ($row, Column $column) =>  '<strong>'.$row['modello'].'</strong>'
        //         )->html()
        //         ->sortable(),
        // );
        // foreach ($this->aDateOfWeeks as $date) {
        //     if (!is_object($date)) {
        //         $date = new DateTime($date['date']);
        //     }
        //     array_push(
        //         $columns,
        //         Column::make(
        //             Carbon::instance($date->modify('next Friday'))->currentOrNextBusinessDay()->format('d/m/Y').' [w_'. ($date->format('W')-1) .']')
        //             ->label(
        //             function ($row) use($date) {
        //                 return $row['w_' . $date->format('W')];
        //             })
        //             ->sortable()
        //     );
        // }
        // return $columns;
    }

    public function filters(): array
    {
        return [
            TextFilter::make('Prodotto', 'product_code')
                ->config([
                    'placeholder' => 'Cerca codice prodotto',
                ])
                ->filter(function (Builder $builder, string $value) {
                    $builder->where('products.code', 'like', '%' . $value . '%');
                }),

            TextFilter::make('Descrizione', 'product_desc')
                ->config([
                    'placeholder' => 'Cerca descrizione',
                ])
                ->filter(function (Builder $builder, string $value) {
                    $builder->where('products.description', 'like', '%' . $value . '%');
                }),

            SelectFilter::make('Delta', 'delta_filter')
                ->options([
                    '' => 'Tutti',
                    'pos' => 'Solo delta positivo',
                    'neg' => 'Solo delta negativo',
                    'zero' => 'Solo delta zero',
                ])
                ->filter(function (Builder $builder, string $value) {
                    if ($value === 'pos') {
                        $builder->having('delta', '>', 0);
                    } elseif ($value === 'neg') {
                        $builder->having('delta', '<', 0);
                    } elseif ($value === 'zero') {
                        // Confronto su decimali: 'delta' = 0 esatto sarebbe fragile.
                        $builder->havingRaw('ABS(delta) < 0.0001');
                    }
                }),
        ];
    }

    // public function filters(): array
    // {
    //     return [
    //         DateFilter::make('Data Prod. [>=]', 'date_prod_from')
    //         ->config([
    //             'half-space' => true,
    //         ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $builder->where('ibp_data_inizio_prod', '>=', $value);
    //             }),

    //         DateFilter::make('Data Prod. [<=]', 'date_prod_to')
    //         ->config([
    //             'half-space' => true,
    //         ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $builder->where('ibp_data_inizio_prod', '<=', $value);
    //             }),

    //         DateFilter::make('Data Consegna [>=]', 'date_from')
    //         ->config([
    //             'half-space' => true,
    //         ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $builder->where('ibp_data_consegna', '>=', $value);
    //             }),

    //         DateFilter::make('Data Consegna [<=]', 'date_to')
    //         ->config([
    //             'half-space' => true,
    //         ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $builder->where('ibp_data_consegna', '<=', $value);
    //             }),

    //         SelectFilter::make('Seleziona Mese', $this->month)
    //         // ->config([
    //         //     'position' => 'bottom',
    //         // ])
    //             ->options([
    //                 'january' => 'Gennaio',
    //                 'february' => 'Febbraio',
    //                 'march' => 'Marzo',
    //                 'april' => 'Aprile',
    //                 'may' => 'Maggio',
    //                 'june' => 'Giugno',
    //                 'july' => 'Luglio',
    //                 'august' => 'Agosto',
    //                 'semptemper' => 'Settembre',
    //                 'october' => 'Ottobre',
    //                 'november' => 'Novembre',
    //                 'december' => 'Dicembre',
    //             ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $this->month = $value;
    //             }),

    //         DateFilter::make('Data Completato [>=]', 'date_complete_from')
    //         ->config([
    //             'position' => 'bottom',
    //             'half-space' => true,
    //         ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $builder->where('completed_date', '>=', $value);
    //             }),

    //         DateFilter::make('Data Completato [<=]', 'date_complete_to')
    //         ->config([
    //             'position' => 'bottom',
    //             'half-space' => true,
    //         ])
    //             ->filter(function (Builder $builder, string $value) {
    //                 $builder->where('completed_date', '<=', $value);
    //             }),


    //     ];
    // }
}
