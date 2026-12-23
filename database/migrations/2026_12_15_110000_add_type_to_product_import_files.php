<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipo di import: 'products' (prodotti + giacenze) oppure 'excluded'
     * (codici esclusi dalla valorizzazione inventario).
     */
    public function up()
    {
        Schema::table('product_import_files', function (Blueprint $table) {
            $table->string('type', 20)->default('products')->after('status');
        });
    }

    public function down()
    {
        Schema::table('product_import_files', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
