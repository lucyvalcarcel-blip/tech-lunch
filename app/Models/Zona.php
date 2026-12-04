<?php  
// ya habia creado las migraciones, y los seder y el modelos. ahora estoy rellenado el modelo porque ya llene la tabla.  


// Las reglas de negocio para la tabla de zonas son: 



namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Columnas que se pueden llenar con create() o update()
#[Fillable(['nombre', 'descripcion', 'estado'])] // "Solo estas columnas se pueden llenar desde el formulario 
class Zona extends Model
{
    // estado llega como true/false, no como "1"/"0"
     protected function casts(): array
    {
        return [
            'estado' => 'boolean', // "Cuando leas estado, entrégalo como true/false"
        ];
    }

    // Una zona tiene muchos pedidos (pedidos.zona_id)
    public function pedidos(): HasMany //una zona tiene muchos pedidos. 
    {
        return $this->hasMany(Pedido::class);
    }

    // Zona::activas() -> solo las zonas que se atienden
    #[Scope]
    protected function activas(Builder $consulta): void
    {
        $consulta->where('estado', true);
    }
}
//