/* Listado de carreras: los filtros se aplican solos y sin recargar la página.
   Se pide la misma dirección con los filtros (filtra el servidor) y solo se
   cambia el bloque de resultados. */
(function () {
    'use strict';
    var form = document.querySelector('[data-filtros]');
    var destino = document.querySelector('[data-resultados]');
    if (!form || !destino) { return; }

    var campos = Array.prototype.slice.call(form.querySelectorAll('input, select'));
    var turno = 0;      // para ignorar respuestas atrasadas
    var espera = null;

    function direccion() {
        var datos = new URLSearchParams();
        campos.forEach(function (c) {
            if (c.value !== '') { datos.set(c.name, c.value); }
        });
        var texto = datos.toString();
        return window.location.pathname + (texto ? '?' + texto : '');
    }

    function cargar() {
        clearTimeout(espera);
        var url = direccion();
        var mio = ++turno;
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                return r.text();
            })
            .then(function (html) {
                if (mio !== turno) { return; }
                var nuevo = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-resultados]');
                if (!nuevo) { throw new Error('sin resultados'); }
                destino.innerHTML = nuevo.innerHTML;
                // La dirección refleja los filtros: se conservan al volver o al compartirla.
                window.history.replaceState(null, '', url);
            })
            .catch(function () {
                if (mio === turno) { window.location.href = url; }   // si falla, carga normal
            });
    }

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        cargar();
    });

    campos.forEach(function (c) {
        if (c.tagName === 'SELECT') {
            c.addEventListener('change', cargar);
        } else {
            c.addEventListener('input', function () {
                clearTimeout(espera);
                espera = setTimeout(cargar, 300);
            });
        }
    });

    // "Limpiar" (en la barra) y "Quitar filtros" (cuando no hay resultados).
    document.addEventListener('click', function (ev) {
        var enlace = ev.target.closest('[data-limpiar]');
        if (!enlace) { return; }
        ev.preventDefault();
        campos.forEach(function (c) { c.value = ''; });
        cargar();
    });
})();
