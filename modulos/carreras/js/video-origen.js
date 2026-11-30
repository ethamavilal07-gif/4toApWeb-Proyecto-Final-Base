/* Ficha: elegir entre poner la dirección del video o subirlo desde la computadora. */
(function () {
    'use strict';
    var opciones = Array.prototype.slice.call(document.querySelectorAll('input[name="video_origen"]'));
    if (!opciones.length) { return; }

    function mostrar() {
        var elegido = opciones.filter(function (o) { return o.checked; })[0];
        var valor = elegido ? elegido.value : 'url';
        Array.prototype.forEach.call(document.querySelectorAll('[data-origen]'), function (caja) {
            caja.hidden = caja.getAttribute('data-origen') !== valor;
        });
    }
    opciones.forEach(function (o) { o.addEventListener('change', mostrar); });
    mostrar();

    // Vista previa del video elegido en la computadora.
    var campo = document.querySelector('input[data-vista-archivo]');
    var vista = campo && document.getElementById(campo.getAttribute('data-vista-archivo'));
    if (!campo || !vista) { return; }
    var original = vista.getAttribute('src') || '';
    var temporal = null;
    campo.addEventListener('change', function () {
        if (temporal) { URL.revokeObjectURL(temporal); temporal = null; }
        var archivo = campo.files && campo.files[0];
        if (archivo) {
            temporal = URL.createObjectURL(archivo);
            vista.src = temporal;
            vista.hidden = false;
        } else if (original) {
            vista.src = original;
            vista.hidden = false;
        } else {
            vista.removeAttribute('src');
            vista.hidden = true;
        }
    });
})();
