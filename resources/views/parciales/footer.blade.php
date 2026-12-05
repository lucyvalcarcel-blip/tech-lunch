<footer class="footer-tl">
    <div class="container pt-5 pb-5">
        <div class="row g-5">
            <div class="col-lg-4 col-md-6">
                <a class="logo" href="{{ route('inicio') }}">
                    <span class="logo-icono"><i class="bi bi-cup-hot-fill"></i></span>
                    <span class="logo-texto">
                        <strong>TECH-<span>LUNCH</span></strong>
                        <small>Astrid Catering · Tecsup Ate</small>
                    </span>
                </a>
                <p class="my-3" style="max-width:300px; line-height:1.7">
                    Reserva tu comida, paga en línea y recógela en el cafetín, sin hacer cola.
                </p>
                <div class="footer-etiqueta mb-2">Medios de pago</div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="footer-pago"><i class="bi bi-phone"></i> Yape</span>
                    <span class="footer-pago"><i class="bi bi-phone"></i> Plin</span>
                    <span class="footer-pago"><i class="bi bi-credit-card"></i> Tarjeta</span>
                </div>
            </div>

            <div class="col-6 col-lg-2">
                <h6 class="footer-titulo">Navegación</h6>
                <ul class="list-unstyled d-grid gap-3 mb-0">
                    <li><a class="footer-enlace" href="{{ Route::has('menu') ? route('menu') : '#' }}"><i class="bi bi-chevron-right"></i> Menú</a></li>
                    <li><a class="footer-enlace" href="{{ route('inicio') }}#ofertas"><i class="bi bi-chevron-right"></i> Ofertas</a></li>
                    <li><a class="footer-enlace" href="{{ Route::has('pedidos.index') ? route('pedidos.index') : '#' }}"><i class="bi bi-chevron-right"></i> Mis pedidos</a></li>
                </ul>
            </div>

            <div class="col-6 col-lg-2">
                <h6 class="footer-titulo">Información</h6>
                <ul class="list-unstyled d-grid gap-3 mb-0">
                    <li><a class="footer-enlace" href="{{ route('acerca-de') }}"><i class="bi bi-chevron-right"></i> Quiénes somos</a></li>
                    <li><a class="footer-enlace" href="{{ route('preguntas') }}"><i class="bi bi-chevron-right"></i> Preguntas frecuentes</a></li>
                    <li><a class="footer-enlace" href="{{ route('contacto') }}"><i class="bi bi-chevron-right"></i> Contacto</a></li>
                </ul>
            </div>

            <div class="col-lg-4 col-md-6">
                <h6 class="footer-titulo">Horario de atención</h6>
                <div class="d-grid gap-3">
                    <div class="footer-dato">
                        <span class="footer-dato-icono"><i class="bi bi-geo-alt"></i></span>
                        <div><small>Ubicación</small>Cafetín de Tecsup, sede Ate</div>
                    </div>
                    <div class="footer-dato">
                        <span class="footer-dato-icono"><i class="bi bi-clock"></i></span>
                        <div><small>Atención</small>Lunes a viernes, de 7:00 a. m. a 5:00 p. m.</div>
                    </div>
                    <div class="footer-dato">
                        <span class="footer-dato-icono"><i class="bi bi-truck"></i></span>
                        <div><small>Delivery en el campus</small>De 12:00 a 3:00 p. m. (+ S/ 2.00)</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="footer-barra">
        <div class="container py-3 d-flex flex-column flex-md-row justify-content-between gap-2 small">
            <span>&copy; {{ date('Y') }} {{ $tienda }} · Grupo 1 · Desarrollo de Aplicaciones en Internet</span>
            <span>Astrid Catering · Tecsup Ate</span>
        </div>
    </div>
</footer>