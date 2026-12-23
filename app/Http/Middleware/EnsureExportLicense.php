<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ProductsController;
use App\Models\InventorySession;
use App\Models\InventorySimple;
use App\Support\ExportLicense;
use Closure;
use Illuminate\Http\Request;

/**
 * Controlla la licenza al momento dell'esportazione, sull'esercizio
 * effettivamente esportato.
 *
 * I pulsanti restano sempre visibili: il blocco scatta solo se l'esercizio
 * richiesto e' diverso da quello coperto dalla licenza.
 */
class EnsureExportLicense
{
    public function handle(Request $request, Closure $next)
    {
        $exerciseYear = $this->exerciseYear($request);

        if (!ExportLicense::allows($exerciseYear)) {
            // Rotta esplicita (non `back()`): il Referer e' controllabile dal
            // client e non va usato come destinazione di redirect.
            $back = $request->routeIs('products_export_proforma')
                ? 'products'
                : 'inventory_stats_simple';

            return redirect()
                ->route($back)
                ->with('error', ExportLicense::denialMessage($exerciseYear));
        }

        return $next($request);
    }

    /**
     * Esercizio della richiesta di export.
     *
     * - proforma: arriva in query string (`?year=`) con il default del
     *   controller, cosi' middleware e export leggono lo stesso valore
     * - export inventario: si ricava dalla sessione inventariale selezionata
     *   tramite gli id delle righe messe in sessione dal componente
     */
    private function exerciseYear(Request $request): ?int
    {
        if ($request->routeIs('products_export_proforma')) {
            return (int) $request->query('year', ProductsController::PROFORMA_DEFAULT_YEAR);
        }

        if ($request->filled('year')) {
            return (int) $request->query('year');
        }

        $invIds = $request->session()->get('invsimple.xlsExport.inv_ids');

        $sessionId = empty($invIds)
            ? null
            : InventorySimple::whereIn('id', (array) $invIds)->value('inventory_session_id');

        // Nessuna riga selezionata: vale l'inventario aperto in sessione.
        $sessionId = $sessionId ?: $request->session()->get('inventory.session.id');

        if (!$sessionId) {
            return null;
        }

        $year = InventorySession::whereKey($sessionId)->value('year');

        return $year !== null ? (int) $year : null;
    }
}
