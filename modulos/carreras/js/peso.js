/**
 * CAR · Aviso de archivo demasiado pesado
 * Uso: <input type="file" data-max-mb="2" data-max-video-mb="30">
 * Al elegir un archivo que se pasa, se avisa en la página y se quita la selección.
 * El servidor vuelve a comprobar el tamaño.
 */
(function () {
    'use strict';

    function avisar(texto) {
        if (typeof HTMLDialogElement !== 'function') { window.alert(texto); return; }
        var d = document.createElement('dialog');
        d.className = 'car-dialogo';
        d.innerHTML = '<form method="dialog" class="car-dialogo__caja">' +
            '<h2 class="car-dialogo__titulo">Archivo muy pesado</h2>' +
            '<p class="car-dialogo__texto"></p>' +
            '<div class="car-dialogo__acciones">' +
            '<button type="submit" class="boton boton--primario">Entendido</button></div></form>';
        d.querySelector('.car-dialogo__texto').textContent = texto;
        d.addEventListener('close', function () { d.remove(); });
        document.body.appendChild(d);
        d.showModal();
    }

    // En captura: se revisa antes de que otros scripts muestren la vista previa.
    document.addEventListener('change', function (ev) {
        var campo = ev.target;
        if (!campo.matches || !campo.matches('input[type="file"][data-max-mb], input[type="file"][data-max-video-mb]')) {
            return;
        }
        var archivo = campo.files && campo.files[0];
        if (!archivo) { return; }
        var esVideo = archivo.type.indexOf('video/') === 0;
        var maximo = parseFloat(campo.getAttribute(esVideo ? 'data-max-video-mb' : 'data-max-mb'));
        if (!maximo) { return; }
        var pesa = archivo.size / (1024 * 1024);
        if (pesa <= maximo) { return; }

        campo.value = '';   // se quita la selección; los demás scripts ya no ven el archivo
        avisar((esVideo ? 'El video «' : 'La foto «') + archivo.name + '» pesa ' + pesa.toFixed(1) +
            ' MB y el máximo es ' + maximo + ' MB. Elige un archivo más ligero.');
    }, true);
})();
