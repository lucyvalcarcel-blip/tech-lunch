<?php

namespace App\Http\Controllers;
use App\Models\Pedido;
use Illuminate\Http\Request;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use App\Models\Zona;
use App\Models\Cupon;   // (Gabriel)
use Illuminate\Validation\Rule;
class PedidoController extends Controller
{
   
    public function index()
{
    $pedidos = Pedido::where('user_id', auth()->id())
        ->withCount('detalles')
        ->latest()
        ->get();

    return view('pedidos.index', compact('pedidos'));
}

    
public function create(Request $request)   // (Gabriel) recibe el ?cupon= del botón "Aplicar"
    {
    $carrito = session('carrito', []);

    if (empty($carrito)) {
        return redirect()->route('menu')->with('error', 'Tu carrito está vacío.');
    }

    // (Ingrid) Se carga la oferta de hoy de cada producto
    // (Lucy) Solo productos ACTIVOS: si el admin desactivó uno, no se vende
    $productos = Producto::activos()->with('ofertaVigente')->whereIn('id', array_keys($carrito))->get();

    // Si llegan menos productos que los del carrito, alguno ya no está disponible
    if ($productos->count() !== count($carrito)) {
        return back()->withInput($request->except('numero_tarjeta', 'cvv'))
            ->with('error', 'Un producto de tu carrito ya no está disponible. Revisa tu carrito.');
    }
    $total = $productos->sum(fn ($producto) => $producto->precioFinal() * $carrito[$producto->id]);


    // NUEVO: solo las zonas que se atienden, ordenadas por nombre (para el <select>)
    $zonas = Zona::activas()->orderBy('nombre')->get(); // (Lucy) para que el cliente pueda elegir la zona de delivery

    // (Gabriel) Cupón: solo para MOSTRAR el descuento antes de pagar.
    // La validación definitiva se repite en store(), al pagar.
    $cupon = null;
    $descuento = 0;
    $errorCupon = null;
    if ($request->filled('cupon')) {
        $cupon = Cupon::vigentes()->where('codigo', strtoupper(trim($request->cupon)))->first();
        if ($cupon) {
            $descuento = $cupon->calcularDescuento($total);
        } else {
            $errorCupon = 'El cupón no existe, ya fue usado o no está vigente.';
        }
    }

    return view('pedidos.create', compact('productos', 'carrito', 'total', 'zonas', 'cupon', 'descuento', 'errorCupon'));
}

    /**
     * Store a newly created resource in storage.
     */
    
    public function store(Request $request)
{

     // ===== 1. VALIDAR =====
    $datos = $request->validate([
        // NUEVO: entrega
                
            'tipo_entrega'     => 'required|in:recojo,delivery',
            // Zona: obligatoria SOLO si es delivery, y debe existir en "zonas" Y estar activa
            'zona_id'          => ['required_if:tipo_entrega,delivery', 'nullable',
                                   Rule::exists('zonas', 'id')->where('estado', true)],
            'aula'             => 'required_if:tipo_entrega,delivery|nullable|string|max:50',
            'referencia'       => 'nullable|string|max:100',
             // Hora: obligatoria SOLO si es delivery, y debe ser una de las claves de HORAS
            'hora'             => ['required_if:tipo_entrega,delivery', 'nullable',
                                   Rule::in(array_keys(Pedido::HORAS)),
                                   // (Lucy) Mínimo 15 minutos de anticipación para preparar el pedido
                                   function ($atributo, $valor, $fallar) {
                                       if (today()->setTimeFromTimeString($valor)->lt(now()->addMinutes(15))) {
                                           $fallar('Esa hora ya pasó o está muy cerca. Elige una hora posterior.');
                                       }
                                   }],

                                
            // Pago
            // (Lucy) Celular peruano: 9 dígitos y empieza con 9
            'celular'          => ['required', 'regex:/^9\d{8}$/'],            
            'metodo_pago'      => 'required|in:yape,plin,debito,credito',
                          
            // Yape o Plin
              // (Lucy) Solo números y no puede repetirse en otro pedido (evita pagar una vez y pedir varias)
            'numero_operacion' => ['required_if:metodo_pago,yape,plin', 'nullable', 'digits_between:6,12',
                                   Rule::unique('pedidos', 'numero_operacion')],
            // Tarjeta
                        // (Lucy) Solo letras (con tildes y ñ) y espacios
            'titular'          => ['required_if:metodo_pago,debito,credito', 'nullable', 'max:60',
                                   'regex:/^[\pL\s]+$/u'],
            'numero_tarjeta'   => ['required_if:metodo_pago,debito,credito', 'nullable',
                function ($atributo, $valor, $fallar) {
                    $digitos = preg_replace('/\D/', '', $valor);
                   // Quita todo lo que no sea número y si no empieza con 4 o 5, o no pasa el algoritmo de Luhn, falla
                    if (! str_starts_with($digitos, '4') && ! str_starts_with($digitos, '5')) {
                        $fallar('Solo aceptamos tarjetas Visa o Mastercard.');


                        // se llama cuando no funciona los controller de arriba 
                    } elseif (! $this->luhnValido($valor)) {
                        $fallar('El número de tarjeta no es válido.');
                    }
                }],

                //revisamos el vencimiento: formato mm/aa y no vencida
            'vencimiento'      => ['required_if:metodo_pago,debito,credito', 'nullable',
                'regex:/^(0[1-9]|1[0-2])\/\d{2}$/',
                function ($atributo, $valor, $fallar) {
                    if (preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $valor)
                        && \Carbon\Carbon::createFromFormat('m/y', $valor)->endOfMonth()->isPast()) {
                        $fallar('La tarjeta está vencida.');
                    }
                }],
            'cvv'              => 'required_if:metodo_pago,debito,credito|nullable|digits:3',
            'cuotas'           => 'required_if:metodo_pago,credito|nullable|integer|in:1,3,6',
            // (Gabriel) Cupón (opcional)
            'cupon'            => 'nullable|string|max:20',
            
            ], [
            // (Lucy) Mensajes propios para las expresiones regulares
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
            'titular.regex' => 'El nombre del titular solo puede tener letras y espacios.',
        ], [



            'zona_id'          => 'zona',
            'hora'             => 'hora de entrega',
            'metodo_pago'      => 'método de pago',
            'numero_operacion' => 'número de operación',
            'numero_tarjeta'   => 'número de tarjeta',
            'cvv'              => 'CVV',
        ]);


    // (Lucy) Si el cafetín ya cerró, no se aceptan pedidos para hoy
    if (now()->gt(today()->setTimeFromTimeString(Pedido::HORA_CIERRE))) {
        return back()->withInput($request->except('numero_tarjeta', 'cvv'))
            ->with('error', 'El cafetín ya cerró (5:00 p. m.). Haz tu pedido mañana.');
    }

   // ===== 2. REVISAR CARRITO =====
    $carrito = session('carrito', []);
    if (empty($carrito)) {
        return redirect()->route('menu');
    }

    // (Ingrid) Se carga la oferta de hoy de cada producto
    $productos = Producto::with('ofertaVigente')->whereIn('id', array_keys($carrito))->get();


    // ===== 3. REVISAR STOCK =====
    foreach ($productos as $producto) {
        if ($carrito[$producto->id] > $producto->stock) {
            return back()->withInput()->with('error', 'Ya no hay stock suficiente de ' . $producto->nombre . '.');
        }
    }

    // NUEVO: hora, límite y costo según el tipo de entrega
    if ($datos['tipo_entrega'] === 'delivery') {
          // Hoy + la hora elegida, por ejemplo hoy 13:00
        $horaEntrega   = today()->setTimeFromTimeString($datos['hora']);
        $limite        = $horaEntrega->copy()->addMinutes(Pedido::MINUTOS_LIMITE);
        // Copia + 10 minutos = hoy 13:10
        $costoDelivery = Pedido::COSTO_DELIVERY;
    } else {
         // Recojo: sin hora; límite = hoy a las 17:00
        $horaEntrega   = null;
        $limite        = today()->setTimeFromTimeString(Pedido::HORA_CIERRE);
        $costoDelivery = 0;
         // Si llenó campos de delivery y luego cambió a recojo, se limpian
        $datos['zona_id'] = null;
        $datos['aula'] = null;
        $datos['referencia'] = null;
    }
    //borra un dato de un arreglo 
    unset($datos['hora']); // "hora" no es una columna: se guarda como hora_entrega

//    preparar los datos de pago 
    // NUEVO: datos del pago
    // ===== 4. TOTAL (calculado por el servidor) =====
    if (in_array($datos['metodo_pago'], ['debito', 'credito'])) {
        $digitos = preg_replace('/\D/', '', $datos['numero_tarjeta']);

        // Simulación: esta tarjeta de prueba siempre es rechazada por el "banco"
        if ($digitos === '4000000000000002') {
            return back()->withInput($request->except('numero_tarjeta', 'cvv'))
                ->with('error', 'El banco rechazó la tarjeta (simulación). Prueba con otra.');
        }

        $datos['tarjeta_marca']    = str_starts_with($digitos, '4') ? 'VISA' : 'MASTERCARD';
        $datos['tarjeta_ultimos4'] = substr($digitos, -4);
        $datos['numero_operacion'] = null;
        if ($datos['metodo_pago'] === 'debito') {
            $datos['cuotas'] = null;
        }
    } else {
        $datos['cuotas'] = null;
    }

    // Por seguridad, el número completo, el CVV, el titular y el vencimiento NO se guardan
    unset($datos['numero_tarjeta'], $datos['cvv'], $datos['titular'], $datos['vencimiento']);



    // (Ingrid) El subtotal usa precioFinal(): precio de oferta si tiene una vigente
    $subtotal = $productos->sum(fn ($p) => $p->precioFinal() * $carrito[$p->id]);

    // (Gabriel) Se VUELVE a validar el cupón al pagar: pudo vencer o usarse mientras tanto
    $cupon = null;
    $descuento = 0;
    if (! empty($datos['cupon'])) {
        $cupon = Cupon::vigentes()->where('codigo', strtoupper(trim($datos['cupon'])))->first();
        if (! $cupon) {
            return back()->withInput($request->except('numero_tarjeta', 'cvv'))
                ->with('error', 'El cupón ya no es válido: no existe, ya fue usado o venció.');
        }
        $descuento = $cupon->calcularDescuento($subtotal);   // el % se aplica a los productos, no al delivery
    }
    unset($datos['cupon']); // "cupon" no es una columna: se guarda como cupon_id

    $total = $subtotal - $descuento + $costoDelivery; // NUEVO: + delivery  (Gabriel) - descuento
     
        // ===== 5. GUARDAR TODO O NADA =====

    $pedido = DB::transaction(function () use ($datos, $productos, $carrito, $total, $horaEntrega, $limite, $costoDelivery, $cupon, $descuento) {

        // (Gabriel) Primero se marca el cupón como Usado, SOLO si sigue Disponible.
        // update() devuelve cuántas filas cambió: 0 = otro pedido lo usó un instante antes.
        if ($cupon) {
            $marcado = Cupon::whereKey($cupon->id)
                ->where('estado', Cupon::DISPONIBLE)
                ->update(['estado' => Cupon::USADO]);

            if ($marcado === 0) {
                return null;   // no se crea nada: el pedido no se registra
            }
        }

        $pedido = Pedido::create($datos + [
            'user_id'        => auth()->id(),
            'hora_entrega'   => $horaEntrega,     // NUEVO
            'limite_entrega' => $limite,          // NUEVO
            'costo_delivery' => $costoDelivery,   // NUEVO
            'cupon_id'       => $cupon?->id,      // (Gabriel)
            'descuento'      => $descuento,       // (Gabriel)
            'total'          => $total,
        ]);

        $pedido->update(['codigo' => 'TL-' . str_pad($pedido->id, 4, '0', STR_PAD_LEFT)]);

        foreach ($productos as $producto) {
            $cantidad = $carrito[$producto->id];
            $pedido->detalles()->create([
                'producto_id'     => $producto->id,
                'cantidad'        => $cantidad,
                // 
                'precio_unitario' => $producto->precioFinal(),               // (Ingrid) precio pagado
                'subtotal'        => $producto->precioFinal() * $cantidad,   // (Ingrid)
            ]);
            $producto->decrement('stock', $cantidad);
        }

        return $pedido;
    });

    // (Gabriel) Si el cupón se usó justo antes, no se registró nada
    if (! $pedido) {
        return back()->withInput($request->except('numero_tarjeta', 'cvv'))
            ->with('error', 'El cupón acaba de ser usado en otro pedido. Intenta sin cupón.');
    }

     // ===== 6 y 7. BORRAR CARRITO Y MOSTRAR TICKET =====
    session()->forget('carrito');

    return redirect()->route('pedidos.show', $pedido)
        ->with('exito', 'Pedido ' . $pedido->codigo . ' registrado.');
}


    // Algoritmo de Luhn: valida que el número de tarjeta sea matemáticamente posible

    private function luhnValido(string $numero): bool
    {//todo lo que no es digito lo remplaza por nada y se queda solo con los digitos
        $digitos = preg_replace('/\D/', '', $numero);

        if (strlen($digitos) !== 16) {
            return false;
        }
//
        $suma = 0;
        foreach (str_split(strrev($digitos)) as $posicion => $digito) {
            $digito = (int) $digito;
            if ($posicion % 2 === 1) {
                $digito *= 2;
                if ($digito > 9) {
                    $digito -= 9;
                }
            }
            $suma += $digito;
        }

        return $suma % 10 === 0;
    }

    public function show(Pedido $pedido)
{
    abort_if($pedido->user_id !== auth()->id(), 403);  // 1. revisar: ¿es tu pedido?

    // NUEVO: también la zona (para mostrar "Pabellón B · Aula 204")
    $pedido->load('detalles.producto' , 'zona', 'cupon');   // (Gabriel) + cupon   // 2. buscar datos en la BD

    return view('pedidos.show', compact('pedido')); // 3. mandar los datos a la vista
}

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Pedido $pedido)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Pedido $pedido)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Pedido $pedido)
    {
        //
    }
}