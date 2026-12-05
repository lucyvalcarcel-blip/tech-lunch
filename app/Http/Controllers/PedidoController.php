<?php

namespace App\Http\Controllers;

use App\Models\Cupon;      // (Gabriel)
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Zona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/*
| PEDIDOS DEL CLIENTE: PROCESO PRINCIPAL 
| El cliente confirma su carrito, elige recojo o delivery, paga y recibe
| su comprobante.
| Ruta: Route::resource('pedidos', ...)->only(['index', 'create', 'store', 'show'])
| en routes/web.php, dentro del middleware 'auth': hay que iniciar sesión.
*/
class PedidoController extends Controller
{
    /*
    | INDEX: "Mis pedidos"
    | Ruta: GET /pedidos
    | Muestra SOLO los pedidos del cliente que inició sesión (auth()->id()).
    | withCount('detalles') cuenta cuántos productos tiene cada pedido, y
    | latest() pone los más nuevos primero.
    */
    public function index()
    {
        $pedidos = Pedido::where('user_id', auth()->id())
            ->withCount('detalles')
            ->latest()
            ->get();

        return view('pedidos.index', compact('pedidos'));
    }

    /*
    | CREATE: pantalla "Confirmar pedido"
    | Ruta: GET /pedidos/create (botón "Continuar" del carrito)
    | Prepara todo lo que necesita la vista pedidos/create:
    | los productos del carrito con su precio de hoy, el total, las zonas
    | para el delivery y, si se pulsó "Aplicar", el cupón.
    */
    public function create(Request $request)   // (Gabriel) recibe el ?cupon= del botón "Aplicar"
    {
        // El carrito vive en la sesión: [id_producto => cantidad]
        $carrito = session('carrito', []);

        if (empty($carrito)) {
            return redirect()->route('menu')->with('error', 'Tu carrito está vacío.');
        }

        // (Ingrid) Cada producto trae su oferta de hoy.
        // (Lucy) Solo productos ACTIVOS: si el admin desactivó uno, no se vende.
        $productos = Producto::activos()->with('ofertaVigente')->whereIn('id', array_keys($carrito))->get();

        // Si llegan menos productos que los del carrito, alguno ya no está disponible
        if ($productos->count() !== count($carrito)) {
            return redirect()->route('menu')
                ->with('error', 'Un producto de tu carrito ya no está disponible. Revisa tu carrito.');
        }

        // Total de los productos (precioFinal = precio de oferta si tiene una vigente)
        $total = $productos->sum(fn ($producto) => $producto->precioFinal() * $carrito[$producto->id]);

        // (Lucy) Solo las zonas que se atienden, ordenadas por nombre, para el <select> de delivery
        $zonas = Zona::activas()->orderBy('nombre')->get();

        // (Gabriel) Cupón: aquí solo se MUESTRA el descuento antes de pagar.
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

    /*
    | STORE: registrar el pedido (botón "Confirmar pedido")
    | Ruta: POST /pedidos
    | Es el corazón del proceso principal. Pasos:
    |   - Validar los datos del formulario.
    |   - Revisar las reglas del negocio (cafetín cerrado, carrito, productos, stock).
    |   - Calcular la hora, el límite y el costo de la entrega.
    |   - Preparar los datos del pago (sin guardar la tarjeta completa).
        -Calcular el total EN EL SERVIDOR (precio de oferta - cupón + delivery).
    |   -Guardar todo dentro de una transacción (todo o nada).
    |   -Vaciar el carrito y mostrar el comprobante.
    | Si algo falla, vuelve al formulario con el error y no guarda nada.
    */
    public function store(Request $request)
    {
        // ===== 1. VALIDAR LOS DATOS DEL FORMULARIO =====
        // validate(reglas, mensajes propios, nombres de los campos)
        $datos = $request->validate([
            // --- Entrega ---
            'tipo_entrega'     => 'required|in:recojo,delivery',
            // Zona: obligatoria SOLO si es delivery, y debe existir en "zonas" Y estar activa
            'zona_id'          => ['required_if:tipo_entrega,delivery', 'nullable',
                                   Rule::exists('zonas', 'id')->where('estado', true)],
            'aula'             => 'required_if:tipo_entrega,delivery|nullable|string|max:50',
            'referencia'       => 'nullable|string|max:100',
            // Hora: obligatoria SOLO si es delivery y debe ser una de las claves de Pedido::HORAS
            'hora'             => ['required_if:tipo_entrega,delivery', 'nullable',
                                   Rule::in(array_keys(Pedido::HORAS)),
                                   // (Lucy) Mínimo 15 minutos de anticipación para preparar el pedido
                                   function ($atributo, $valor, $fallar) {
                                       if (today()->setTimeFromTimeString($valor)->lt(now()->addMinutes(15))) {
                                           $fallar('Esa hora ya pasó o está muy cerca. Elige una hora posterior.');
                                       }
                                   }],

            // --- Contacto y método de pago ---
            // (Lucy) Celular peruano: 9 dígitos y empieza con 9
            'celular'          => ['required', 'regex:/^9\d{8}$/'],
            'metodo_pago'      => 'required|in:yape,plin,debito,credito',

            // --- Yape o Plin ---
            // (Lucy) Solo números y no puede repetirse en otro pedido (evita pagar una vez y pedir varias)
            'numero_operacion' => ['required_if:metodo_pago,yape,plin', 'nullable', 'digits_between:6,12',
                                   Rule::unique('pedidos', 'numero_operacion')],

            // --- Tarjeta (débito o crédito) ---
            // (Lucy) Titular: solo letras (con tildes y ñ) y espacios
            'titular'          => ['required_if:metodo_pago,debito,credito', 'nullable', 'max:60',
                                   'regex:/^[\pL\s]+$/u'],
            // Número: solo Visa (empieza con 4) o Mastercard (empieza con 5) y debe pasar Luhn
            'numero_tarjeta'   => ['required_if:metodo_pago,debito,credito', 'nullable',
                function ($atributo, $valor, $fallar) {
                    $digitos = preg_replace('/\D/', '', $valor);   // deja solo los dígitos
                    if (! str_starts_with($digitos, '4') && ! str_starts_with($digitos, '5')) {
                        $fallar('Solo aceptamos tarjetas Visa o Mastercard.');
                    } elseif (! $this->luhnValido($valor)) {        // algoritmo de Luhn (más abajo)
                        $fallar('El número de tarjeta no es válido.');
                    }
                }],
            // Vencimiento: formato MM/AA y que no haya pasado (vence el último día de su mes)
            'vencimiento'      => ['required_if:metodo_pago,debito,credito', 'nullable',
                'regex:/^(0[1-9]|1[0-2])\/\d{2}$/',
                function ($atributo, $valor, $fallar) {
                    if (preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $valor)
                        && \Carbon\Carbon::createFromFormat('m/y', $valor)->endOfMonth()->isPast()) {
                        $fallar('La tarjeta está vencida.');
                    }
                }],
            'cvv'              => 'required_if:metodo_pago,debito,credito|nullable|digits:3',
            // Cuotas: solo con crédito
            'cuotas'           => 'required_if:metodo_pago,credito|nullable|integer|in:1,3,6',

            // (Gabriel) Cupón (opcional)
            'cupon'            => 'nullable|string|max:20',
        ], [
            // (Lucy) Mensajes propios para las expresiones regulares
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
            'titular.regex' => 'El nombre del titular solo puede tener letras y espacios.',
        ], [
            // Nombres legibles para los mensajes de error ("zona" y no "zona_id")
            'zona_id'          => 'zona',
            'hora'             => 'hora de entrega',
            'metodo_pago'      => 'método de pago',
            'numero_operacion' => 'número de operación',
            'numero_tarjeta'   => 'número de tarjeta',
            'cvv'              => 'CVV',
        ]);

        // ===== 2. REGLAS DEL NEGOCIO =====
        // (Lucy) Si el cafetín ya cerró, no se aceptan pedidos para hoy
        if (now()->gt(today()->setTimeFromTimeString(Pedido::HORA_CIERRE))) {
            return back()->withInput($request->except('numero_tarjeta', 'cvv'))
                ->with('error', 'El cafetín ya cerró (5:00 p. m.). Haz tu pedido mañana.');
        }

        // El carrito no puede estar vacío
        $carrito = session('carrito', []);
        if (empty($carrito)) {
            return redirect()->route('menu');
        }

        // (Ingrid) Cada producto trae su oferta de hoy.
        // (Lucy) Solo productos ACTIVOS: se vuelve a revisar al pagar, por si el admin
        // desactivó uno mientras el cliente llenaba el formulario.
        $productos = Producto::activos()->with('ofertaVigente')->whereIn('id', array_keys($carrito))->get();

        if ($productos->count() !== count($carrito)) {
            return back()->withInput($request->except('numero_tarjeta', 'cvv'))
                ->with('error', 'Un producto de tu carrito ya no está disponible. Revisa tu carrito.');
        }

        // Debe haber stock suficiente de cada producto
        foreach ($productos as $producto) {
            if ($carrito[$producto->id] > $producto->stock) {
                return back()->withInput($request->except('numero_tarjeta', 'cvv'))
                    ->with('error', 'Ya no hay stock suficiente de ' . $producto->nombre . '.');
            }
        }

        // ===== 3. ENTREGA: hora, límite y costo =====
        if ($datos['tipo_entrega'] === 'delivery') {
            // Hoy + la hora elegida (por ejemplo, hoy 13:00)
            $horaEntrega   = today()->setTimeFromTimeString($datos['hora']);
            // Límite: una copia + 10 minutos (hoy 13:10). copy() evita cambiar $horaEntrega
            $limite        = $horaEntrega->copy()->addMinutes(Pedido::MINUTOS_LIMITE);
            $costoDelivery = Pedido::COSTO_DELIVERY;   // S/ 2.00
        } else {
            // Recojo: sin hora; se le espera hasta la hora de cierre (hoy 17:00)
            $horaEntrega   = null;
            $limite        = today()->setTimeFromTimeString(Pedido::HORA_CIERRE);
            $costoDelivery = 0;
            // Si llenó los campos de delivery y luego cambió a recojo, se limpian
            $datos['zona_id'] = null;
            $datos['aula'] = null;
            $datos['referencia'] = null;
        }
        // "hora" no es una columna: se guarda como hora_entrega. unset() la quita del arreglo
        unset($datos['hora']);

        // ===== 4. PAGO (simulado) =====
        if (in_array($datos['metodo_pago'], ['debito', 'credito'])) {
            $digitos = preg_replace('/\D/', '', $datos['numero_tarjeta']);

            // Simulación: esta tarjeta de prueba siempre es rechazada por el "banco"
            if ($digitos === '4000000000000002') {
                return back()->withInput($request->except('numero_tarjeta', 'cvv'))
                    ->with('error', 'El banco rechazó la tarjeta (simulación). Prueba con otra.');
            }

            // Solo se guarda la marca y los últimos 4 dígitos (norma PCI DSS)
            $datos['tarjeta_marca']    = str_starts_with($digitos, '4') ? 'VISA' : 'MASTERCARD';
            $datos['tarjeta_ultimos4'] = substr($digitos, -4);
            $datos['numero_operacion'] = null;
            if ($datos['metodo_pago'] === 'debito') {
                $datos['cuotas'] = null;   // las cuotas son solo para crédito
            }
        } else {
            $datos['cuotas'] = null;       // Yape o Plin: sin cuotas
        }

        // Por seguridad, el número completo, el CVV, el titular y el vencimiento NO se guardan
        unset($datos['numero_tarjeta'], $datos['cvv'], $datos['titular'], $datos['vencimiento']);

        // ===== 5. TOTAL (calculado por el servidor, no por la pantalla) =====
        // (Ingrid) Subtotal con precioFinal(): precio de oferta si tiene una vigente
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
        unset($datos['cupon']);   // "cupon" no es una columna: se guarda como cupon_id

        $total = $subtotal - $descuento + $costoDelivery;

        // ===== 6. GUARDAR TODO O NADA (transacción) =====
        // Si algo falla dentro, se deshace todo: no queda un pedido a medias.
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

            // Se crea el pedido con los datos validados + los calculados
            $pedido = Pedido::create($datos + [
                'user_id'        => auth()->id(),
                'hora_entrega'   => $horaEntrega,
                'limite_entrega' => $limite,
                'costo_delivery' => $costoDelivery,
                'cupon_id'       => $cupon?->id,      // (Gabriel)
                'descuento'      => $descuento,       // (Gabriel)
                'total'          => $total,
            ]);

            // Código para el cliente con el id: 5 -> TL-0005
            $pedido->update(['codigo' => 'TL-' . str_pad($pedido->id, 4, '0', STR_PAD_LEFT)]);

            // Un detalle por producto, con el precio pagado, y se descuenta el stock
            foreach ($productos as $producto) {
                $cantidad = $carrito[$producto->id];
                $pedido->detalles()->create([
                    'producto_id'     => $producto->id,
                    'cantidad'        => $cantidad,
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

        // ===== 7. VACIAR EL CARRITO Y MOSTRAR EL COMPROBANTE =====
        session()->forget('carrito');

        return redirect()->route('pedidos.show', $pedido)
            ->with('exito', 'Pedido ' . $pedido->codigo . ' registrado.');
    }

    /*
    | LUHN VÁLIDO: algoritmo de Luhn para el número de tarjeta
    | Función privada: solo la usa la validación de store().
    | Comprueba que el número sea matemáticamente válido (detecta errores
    | de tipeo). No comprueba si la tarjeta existe ni si tiene saldo.
    */
    private function luhnValido(string $numero): bool
    {
        // Deja solo los dígitos: "5555 5555 ..." -> "5555555555..."
        $digitos = preg_replace('/\D/', '', $numero);

        // Visa y Mastercard tienen 16 dígitos
        if (strlen($digitos) !== 16) {
            return false;
        }

        // De derecha a izquierda: uno de cada dos dígitos se duplica;
        // si pasa de 9, se le resta 9. Luego se suma todo.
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

        // Es válido si la suma es múltiplo de 10
        return $suma % 10 === 0;
    }

    /*
    | SHOW: comprobante del pedido
    | Ruta: GET /pedidos/{pedido} (route model binding: Laravel lo busca solo)
    | 1. abort_if: solo el dueño puede ver su pedido (si no, error 403).
    | 2. load(): trae los detalles con sus productos, la zona y el cupón.
    | 3. Envía todo a la vista pedidos/show.
    */
    public function show(Pedido $pedido)
    {
        abort_if($pedido->user_id !== auth()->id(), 403);

        $pedido->load('detalles.producto', 'zona', 'cupon');   // (Gabriel) + cupon

        return view('pedidos.show', compact('pedido'));
    }
}