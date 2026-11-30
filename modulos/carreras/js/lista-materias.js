/* Materias guardadas: buscador, filtros y paginación sin recargar la página.
   Sin JavaScript se ve la tabla completa. */
(function () {
    'use strict';
    var caja = document.querySelector('[data-lista-materias]');
    if (!caja) { return; }

    var POR_PAGINA = 10;
    var filas = Array.prototype.slice.call(caja.querySelectorAll('tbody tr'));
    var buscar = caja.querySelector('#buscar_materia');
    var cuatri = caja.querySelector('#filtro_cuatri');
    var unidades = caja.querySelector('#filtro_unidades');
    var conteo = caja.querySelector('[data-conteo]');
    var vacio = caja.querySelector('[data-sin-resultados]');
    var tabla = caja.querySelector('.tabla-envoltura');
    var paginas = caja.querySelector('[data-paginas]');
    var llave = 'car-materias-' + caja.getAttribute('data-lista-materias');
    var pagina = 1;

    // Sin acentos ni mayúsculas, para que "fisica" encuentre "FÍSICA".
    function plano(texto) {
        return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }

    // Se recuerda la búsqueda y la página al volver de editar o eliminar.
    try {
        var previo = JSON.parse(sessionStorage.getItem(llave) || 'null');
        if (previo) {
            buscar.value = previo.texto;
            cuatri.value = previo.cuatri;
            unidades.value = previo.unidades;
            if (cuatri.selectedIndex < 0) { cuatri.value = ''; }
            if (unidades.selectedIndex < 0) { unidades.value = ''; }
            pagina = previo.pagina || 1;
        }
    } catch (e) { /* sin almacenamiento */ }

    function boton(texto, destino, actual, etiqueta) {
        var li = document.createElement('li');
        var el = document.createElement(actual || destino === null ? 'span' : 'a');
        el.textContent = texto;
        if (etiqueta) { el.setAttribute('aria-label', etiqueta); }
        if (actual) { el.setAttribute('aria-current', 'page'); }
        if (!actual && destino === null) { el.setAttribute('aria-disabled', 'true'); el.className = 'car-pagina-inactiva'; }
        if (el.tagName === 'A') {
            el.href = '#';
            el.addEventListener('click', function (ev) {
                ev.preventDefault();
                pagina = destino;
                pintar();
            });
        }
        li.appendChild(el);
        paginas.appendChild(li);
    }

    function pintar() {
        var texto = plano(buscar.value);
        var visibles = filas.filter(function (f) {
            return (!texto || plano(f.getAttribute('data-texto')).indexOf(texto) !== -1)
                && (!cuatri.value || f.getAttribute('data-cuatri') === cuatri.value)
                && (!unidades.value || f.getAttribute('data-unidades') === unidades.value);
        });
        var total = Math.max(1, Math.ceil(visibles.length / POR_PAGINA));
        pagina = Math.min(Math.max(1, pagina), total);
        var desde = (pagina - 1) * POR_PAGINA;
        var enPagina = visibles.slice(desde, desde + POR_PAGINA);

        filas.forEach(function (f) { f.classList.toggle('car-oculto', enPagina.indexOf(f) === -1); });
        vacio.classList.toggle('car-oculto', visibles.length > 0);
        tabla.classList.toggle('car-oculto', visibles.length === 0);

        conteo.textContent = visibles.length === filas.length
            ? filas.length + (filas.length === 1 ? ' materia' : ' materias')
            : visibles.length + ' de ' + filas.length + ' materias';
        if (visibles.length > POR_PAGINA) {
            conteo.textContent += ' · mostrando ' + (desde + 1) + ' a ' + (desde + enPagina.length);
        }

        paginas.textContent = '';
        if (total > 1) {
            boton('‹', pagina > 1 ? pagina - 1 : null, false, 'Página anterior');
            for (var n = 1; n <= total; n++) { boton(String(n), n, n === pagina); }
            boton('›', pagina < total ? pagina + 1 : null, false, 'Página siguiente');
        }

        try {
            sessionStorage.setItem(llave, JSON.stringify(
                { texto: buscar.value, cuatri: cuatri.value, unidades: unidades.value, pagina: pagina }));
        } catch (e) { /* sin almacenamiento */ }
    }

    function filtrar() { pagina = 1; pintar(); }

    buscar.addEventListener('input', filtrar);
    cuatri.addEventListener('change', filtrar);
    unidades.addEventListener('change', filtrar);
    caja.querySelector('[data-limpiar]').addEventListener('click', function () {
        buscar.value = '';
        cuatri.value = '';
        unidades.value = '';
        filtrar();
    });

    caja.querySelector('[data-buscador]').classList.remove('car-oculto');
    pintar();
})();
