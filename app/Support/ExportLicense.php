<?php

namespace App\Support;

/**
 * Licenza per le esportazioni di inventario e statistiche.
 *
 * La licenza copre un singolo esercizio (anno): l'esportazione e' consentita
 * solo se l'esercizio esportato coincide con quello configurato in `.env`.
 * I pulsanti restano sempre visibili: il controllo avviene sull'esecuzione
 * dell'export (vedi EnsureExportLicense).
 */
class ExportLicense
{
    /**
     * Esercizio coperto dalla licenza configurata.
     */
    public static function year(): int
    {
        return (int) config('license.export.year', (int) date('Y'));
    }

    /**
     * Il flag della licenza e' acceso (a prescindere dall'esercizio).
     */
    public static function isActive(): bool
    {
        return (bool) config('license.export.enabled');
    }

    /**
     * L'esercizio indicato e' coperto dalla licenza.
     */
    public static function allows(?int $exerciseYear): bool
    {
        return static::isActive()
            && $exerciseYear !== null
            && $exerciseYear === static::year();
    }

    /**
     * Licenza valida per l'esercizio in corso.
     */
    public static function isEnabled(): bool
    {
        return static::allows((int) date('Y'));
    }

    /**
     * Messaggio da mostrare all'utente quando l'export viene bloccato.
     */
    public static function denialMessage(?int $exerciseYear = null): string
    {
        $exerciseYear = $exerciseYear ?? (int) date('Y');

        if (!static::isActive()) {
            return 'Licenza non abilitata. Le esportazioni relative all\'esercizio '
                . $exerciseYear . ' sono disabilitate: contattare l\'amministratore.';
        }

        return 'Licenza non abilitata per l\'esercizio ' . $exerciseYear
            . ': le esportazioni sono consentite solo per l\'esercizio ' . static::year()
            . '. Contattare l\'amministratore.';
    }
}
