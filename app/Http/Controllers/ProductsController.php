<?php

namespace App\Http\Controllers;

use App\Exports\ProductsProformaExport;
use Carbon\Carbon;
use Excel;
use Illuminate\Http\Request;

class ProductsController extends Controller
{
    public function index(Request $req)
    {
        return view('mcslide.products');
    }

    /**
     * Proforma Excel del file di import prodotti, con le giacenze dell'anno richiesto.
     */
    public function exportProforma(Request $req)
    {
        $year = (int) $req->query('year', 2026);
        $filename = 'Prodotti_Proforma_' . $year . '_' . Carbon::now()->format('YmdHis') . '.xlsx';

        return Excel::download(new ProductsProformaExport($year), $filename);
    }
}
