<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * La tabella `jobs` serve alla coda su database (QUEUE_CONNECTION=database):
     * ProductsJobImport / WarehouseJobImport finiscono sulla coda `importFiles`.
     * E' protetta da hasTable perche' su istanze gia' avviate la tabella puo'
     * esistere senza che esista il file di migration (creata a mano in passato).
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('jobs')) {
            return;
        }

        Schema::create('jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('jobs');
    }
};
