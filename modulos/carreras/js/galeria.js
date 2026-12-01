/* Fotos del carrusel: subir y borrar sin recargar la página.
   El formulario se envía igual que siempre (el servidor valida y guarda) y de
   la respuesta solo se cambian los cuadros, el contador y los avisos.
   Cargar DESPUÉS de confirmar.js. */
(function () {
    'use strict';
    var galeria = document.getElementById('galeria-admin');
    if (!galeria || !window.fetch) { return; }

    var avisos = document.createElement('div');
    avisos.className = 'car-avisos';
    avisos.setAttribute('aria-live', 'polite');
    document.body.appendChild(avisos);
    var ocupado = false;

    function avisar(clase, texto) {
        var a = document.createElement('div');
        a.className = 'alerta ' + clase;
        a.setAttribute('role', clase === 'alerta--error' ? 'alert' : 'status');
        var p = document.createElement('p');
        p.textContent = texto;
        a.appendChild(p);
        avisos.appendChild(a);
        setTimeout(function () { a.remove(); }, clase === 'alerta--error' ? 9000 : 4000);
    }

    function cambiarLugar(doc, n) {
        var actual = galeria.querySelector('[data-lugar="' + n + '"]');
        var nuevo = doc.querySelector('#galeria-admin [data-lugar="' + n + '"]');
        if (!actual || !nuevo) { return; }
        nuevo = document.importNode(nuevo, true);
        actual.replaceWith(nuevo);
        if (window.carVistaPrevia) {
            Array.prototype.forEach.call(nuevo.querySelectorAll('input[data-vista]'), window.carVistaPrevia);
        }
    }

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        // defaultPrevented: falta confirmar el borrado (lo maneja confirmar.js).
        if (!form.matches || !form.matches('form[data-galeria-envio]') || ev.defaultPrevented) { return; }
        ev.preventDefault();
        if (ocupado) { return; }
        ocupado = true;

        var datos = new FormData(form);
        var lugar = datos.get('lugar');   // solo viene al borrar; al subir son todos
        var boton = form.querySelector('button[type="submit"]');
        var texto = boton.textContent;
        boton.disabled = true;
        boton.textContent = lugar ? 'Borrando…' : 'Subiendo…';

        fetch(form.getAttribute('action') || window.location.href,
            { method: 'POST', body: datos, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                return r.text();
            })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var conteo = doc.querySelector('[data-galeria-conteo]');
                // Sesión vencida u otra página: se carga normal para que se vea qué pasó.
                if (!conteo) { window.location.reload(); return; }

                if (lugar) {
                    cambiarLugar(doc, lugar);   // las fotos elegidas en otros cuadros se conservan
                } else {
                    for (var n = 1; n <= 6; n++) { cambiarLugar(doc, n); }
                }
                document.querySelector('[data-galeria-conteo]').textContent = conteo.textContent;
                galeria.dispatchEvent(new Event('car:repintar'));

                Array.prototype.forEach.call(doc.querySelectorAll('.alerta--exito, .alerta--error'), function (a) {
                    avisar(a.classList.contains('alerta--error') ? 'alerta--error' : 'alerta--exito', a.textContent.trim());
                });
            })
            .catch(function () {
                avisar('alerta--error', 'No se pudo guardar. Revisa tu conexión e inténtalo de nuevo.');
            })
            .then(function () {
                ocupado = false;
                boton.disabled = false;
                boton.textContent = texto;
            });
    });
})();
