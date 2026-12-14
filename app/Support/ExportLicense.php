<?php

namespace App\Support;

/**
 * Licenza per le esportazioni di inventario e statistiche.
 *
 * La licenza vale per un singolo anno: serve il flag abilitato e l'anno
 * corrente che coincide con quello indicato in .env.
 */
class ExportLicense
{
    /**
     * Anno a cui si riferisce la licenza configurata.
     */
    public static function year(): int
    {
        return (int) config('license.export.year', (int) date('Y'));
    }

    /**
     * Vero solo se la licenza e' attiva per l'anno in corso.
     */
    public static function isEnabled(): bool
    {
        if (!config('license.export.enabled')) {
            return false;
        }

        return static::year() === (int) date('Y');
    }

    /**
     * Messaggio da mostrare all'utente quando la licenza non e' attiva.
     */
    public static function denialMessage(): string
    {
        return 'Licenza non abilitata per l\'anno ' . date('Y')
            . '. Le esportazioni di inventario e statistiche sono disabilitate:'
            . ' contattare l\'amministratore.';
    }
}
