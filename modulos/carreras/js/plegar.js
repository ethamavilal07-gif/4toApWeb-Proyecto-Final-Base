/* Botón que muestra u oculta la selección de archivos de una sección (galería). */
(function () {
    'use strict';
    Array.prototype.forEach.call(document.querySelectorAll('[data-plegar]'), function (boton) {
        var id = boton.getAttribute('data-plegar');
        var caja = document.getElementById(id);
        if (!caja) { return; }
        var abierto = false;

        function pintar() {
            var partes = Array.prototype.slice.call(caja.querySelectorAll('.car-plegado'))
                .concat(Array.prototype.slice.call(document.querySelectorAll('[data-plegado-de="' + id + '"]')));
            partes.forEach(function (p) { p.classList.toggle('car-oculto', !abierto); });
            boton.textContent = boton.getAttribute(abierto ? 'data-texto-cerrar' : 'data-texto-abrir');
            boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        }
        boton.addEventListener('click', function () { abierto = !abierto; pintar(); });
        caja.addEventListener('car:repintar', pintar);
        pintar();
    });
})();
