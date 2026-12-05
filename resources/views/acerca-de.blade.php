<x-layout>
    <x-slot:titulo>Quiénes somos</x-slot>

    {{-- Cabecera --}}
    <section class="satin-azul text-white py-5">
        <div class="container">
            <h1 class="fw-bold mb-2">Quiénes somos</h1>
            <p class="mb-0" style="opacity:.9">Conoce {{ $tienda }}, el sistema de pedidos del cafetín de Tecsup Ate.</p>
        </div>
    </section>

    <section class="py-5">
        <div class="container py-4">

            {{-- Qué es TECH-LUNCH --}}
            <div class="row g-5 align-items-center mb-5 pb-4">
                <div class="col-lg-7">
                    <div class="mb-4">
                        <span class="insignia insignia-oferta">
                            <i class="bi bi-cup-hot me-1"></i> Tu break sin esperas
                        </span>
                    </div>
                    <h2 class="display-6 fw-bold mb-4">¿Qué es <span class="text-azul">{{ $tienda }}</span>?</h2>
                    <p class="mb-3 lh-lg">
                        Es la forma más rápida e inteligente de disfrutar
                        <strong>el menú del cafetín Astrid Catering en Tecsup Ate</strong>.
                        Pensado para que estudiantes, docentes y personal administrativo
                        aprovechen cada minuto de su descanso sin perder tiempo en filas largas.
                    </p>
                    <p class="mb-0 lh-lg">
                        Explora los platos del día desde tu celular o laptop, paga en segundos con
                        Yape, Plin o tarjeta, y decide cómo recibir tu orden con tu código único:
                        <strong>retírala lista en barra o pídela directo a tu aula.</strong>
                    </p>

                    <div class="d-flex flex-wrap gap-3 mt-4">
                        @foreach ($detalles as $detalle)
                            <span class="d-inline-flex align-items-center gap-2 small px-3 py-2 rounded-pill bg-white border">
                                <i class="bi {{ $detalle['icono'] }} text-azul"></i>{{ $detalle['texto'] }}
                            </span>
                        @endforeach
                    </div>
                </div>
                <div class="col-lg-5">
                    <x-info-cafetin />
                </div>
            </div>

            {{-- Lo que ofrecemos --}}
            <div class="text-center mb-5">
                <h2 class="h3 fw-bold seccion-titulo d-inline-block">Lo que te ofrecemos</h2>
                <p class="text-gris mt-3 mb-0">Todo lo que necesitas para almorzar sin perder tu descanso.</p>
            </div>
            <div class="row g-4 mb-5 pb-4">
                @foreach ($valores as $valor)
                    <div class="col-md-4">
                        <div class="tarjeta p-4 py-5 h-100 text-center">
                            <div class="icono-circulo satin-amarillo mx-auto mb-4">
                                <i class="bi {{ $valor['icono'] }}"></i>
                            </div>
                            <h3 class="h5 fw-bold mb-3">{{ $valor['titulo'] }}</h3>
                            <p class="text-gris mb-0 lh-lg">{{ $valor['texto'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Equipo --}}
            <div class="text-center mb-5">
                <h2 class="h3 fw-bold seccion-titulo d-inline-block">Equipo de desarrollo</h2>
                <p class="text-gris mt-3 mb-0">Grupo 1 · Desarrollo de Aplicaciones en Internet · Tecsup</p>
            </div>
            <div class="row g-4 mb-5 pb-4">
                @foreach ($equipo as $integrante)
                    <div class="col-6 col-md-3">
                        <div class="tarjeta p-4 h-100 text-center">
                            <span class="satin-azul text-white fw-bold d-inline-flex align-items-center justify-content-center mb-3"
                                  style="width:56px;height:56px;border-radius:50%">
                                {{ $integrante['iniciales'] }}
                            </span>
                            <strong class="d-block small mb-1">{{ $integrante['nombre'] }}</strong>
                            <small class="text-gris">{{ $integrante['area'] }}</small>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Invitación a pedir --}}
            <div class="satin-azul text-white text-center p-5" style="border-radius:24px">
                <h2 class="h3 fw-bold mb-3">¿Listo para pedir sin hacer cola?</h2>
                <p class="mb-4" style="opacity:.9">Elige tus platos y recógelos listos apenas salgas de clase.</p>
                <a href="{{ route('menu') }}" class="btn btn-tl-amarillo">
                    <i class="bi bi-journal-text me-2"></i>Ver menú
                </a>
            </div>

        </div>
    </section>
</x-layout>