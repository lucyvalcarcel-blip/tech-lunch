<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {

// 

    // --- lucy - 2  cree la tabla de zonas para poder tener un listado de zonas y poder asignarlas a los pedidos, ya que en la tabla de pedidos no se puede poner un campo de texto para la zona, ya que se tiene que seleccionar de un listado de zonas predefinidas. --- lucy
        Schema::create('zonas', function (Blueprint $table) {
            $table->id();
             // Nombre de la zona: no se puede repetir no puede haber dos zonas con el mismo nombre, por ejemplo "Aula 101"
            $table->string('nombre', 50)->unique();
            // Ayuda para el cliente, por ejemplo "Aulas 101 a 115" es opcional 
            $table->string('descripcion', 100)->nullable();
            // true = se atiende; false = desactivada (eliminación lógica) nace activa 
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zonas');
    }
};
