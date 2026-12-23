<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prodotti che si inventariano ma non entrano nella valorizzazione
     * dell'inventario (es. imballaggi). Restano fuori dagli export di
     * inventario standard e finiscono solo nell'export dedicato.
     */
    public function up()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('exclude_inventory_valuation')->default(false)->after('enabled');
            $table->index('exclude_inventory_valuation');
        });
    }

    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['exclude_inventory_valuation']);
            $table->dropColumn('exclude_inventory_valuation');
        });
    }
};
