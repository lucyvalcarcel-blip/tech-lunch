<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/*

| CRUD DE CATEGORÍAS


| Ruta: Route::resource('categorias', ...)->except(['show']) en routes/web.php,
| dentro del grupo con los middleware 'auth' y 'role:administrador':
| solo el administrador puede entrar.

*/
class CategoriaController extends Controller
{
    /*
    
    | INDEX: listar las categorías
    
    | Ruta: GET /admin/categorias
    | Muestra la tabla con todas las categorías (activas e inactivas).
    | withCount('productos') cuenta cuántos productos tiene cada una en la
    | misma consulta (crea $categoria->productos_count), sin el problema N+1.
    */
    public function index()
    {
        $categorias = Categoria::withCount('productos')
            ->orderBy('nombre')
            ->get();

        return view('admin.categorias.index', compact('categorias'));
    }

    /*

    | CREATE: mostrar el formulario para una categoría nueva
    | Ruta: GET /admin/categorias/create
    | Envía una categoría vacía con estado = true, para que el formulario
    | aparezca con "Activa" ya elegido.


    */
    public function create()
    {
        $categoria = new Categoria(['estado' => true]);

        return view('admin.categorias.create', compact('categoria'));
    }

    /*
    | STORE: guardar la categoría nueva

    | Ruta: POST /admin/categorias
    Valida los datos del formulario:
    |    - nombre: obligatorio, máximo 50 caracteres y ÚNICO en la tabla.
    |    - descripción e ícono: opcionales.
    |    - estado: obligatorio, verdadero o falso.
    Si algo falla, Laravel vuelve al formulario con los errores.
    Si todo está bien, la guarda y vuelve al listado con un mensaje verde.
    */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50', 'unique:categorias,nombre'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'icono' => ['nullable', 'string', 'max:50'],
            'estado' => ['required', 'boolean'],
        ]);

        Categoria::create($datos);

        return redirect()->route('admin.categorias.index')
            ->with('exito', 'Categoría registrada correctamente.');
    }

    /*
    | SHOW: no se usa

    | La ruta tiene ->except(['show']): no hay una página de detalle,
    | porque toda la información ya se ve en el listado.
    */
    public function show(Categoria $categoria)
    {
        //
    }

    /*
    | EDIT: mostrar el formulario con los datos de la categoría
    
    | Ruta: GET /admin/categorias/{categoria}/edit
    | Route model binding: Laravel toma el {categoria} de la URL y busca la
    | categoría solo. Si no existe, responde 404.
    */
    public function edit(Categoria $categoria)
    {
        return view('admin.categorias.edit', compact('categoria'));
    }

    /*
    | UPDATE: guardar los cambios (y REACTIVAR una categoría)
    | Ruta: PUT /admin/categorias/{categoria}
    | Usa las mismas reglas que store(), pero el nombre usa
    | Rule::unique(...)->ignore($categoria->id): así no choca con su propio
    | nombre si se guarda sin cambiarlo.
    | Como guarda también el 'estado', si en Editar se elige "Activa",
    | aquí la categoría vuelve a estar activa.
    */
    public function update(Request $request, Categoria $categoria)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50', Rule::unique('categorias', 'nombre')->ignore($categoria->id)],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'icono' => ['nullable', 'string', 'max:50'],
            'estado' => ['required', 'boolean'],
        ]);

        $categoria->update($datos);

        return redirect()->route('admin.categorias.index')
            ->with('exito', 'Categoría actualizada correctamente.');
    }

    /*
    | DESTROY: DESACTIVAR la categoría (eliminación lógica)
    | Ruta: DELETE /admin/categorias/{categoria}
    | Se llama desde el botón rojo del listado: un formulario con @csrf y
    | @method('DELETE'), porque HTML solo envía GET y POST.
    | NO borra la fila: solo cambia estado a false. Así no se pierden los
    | productos que pertenecen a esta categoría ni el historial de pedidos.
    | La categoría deja de verse en el menú (scope activas()) y se puede
    | volver a activar desde Editar (método update).
    */
    public function destroy(Categoria $categoria)
    {
        $categoria->update(['estado' => false]);

        return redirect()->route('admin.categorias.index')
            ->with('exito', 'Categoría desactivada correctamente.');
    }
}