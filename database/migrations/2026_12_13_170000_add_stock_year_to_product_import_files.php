<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anno di giacenza a cui si riferisce il file di import prodotti.
     * Prima era hardcoded a 2026 dentro ProductsImport.
     */
    public function up()
    {
        Schema::table('product_import_files', function (Blueprint $table) {
            $table->unsignedSmallInteger('stock_year')
                ->default((int) date('Y'))
                ->after('status');
        });
    }

    public function down()
    {
        Schema::table('product_import_files', function (Blueprint $table) {
            $table->dropColumn('stock_year');
        });
    }
};
