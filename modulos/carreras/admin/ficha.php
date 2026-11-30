<?php
/**
 * CAR · Alta y edición de la ficha (textos y portada)
 * Se identifica por ?carrera=ID. Solo se edita en borrador.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../nucleo/comun.php';

requerir_rol('editor', 'coordinacion');

require_once __DIR__ . '/../includes/consultas.php';
require_once __DIR__ . '/../includes/panel.php';

const CARPETA_SUBIDAS = __DIR__ . '/../uploads';
const CAR_VIDEO_MAX_MB = 30;

$carreraId = entero(get('carrera'));
$carrera   = $carreraId !== null ? carrera($carreraId) : null;
if ($carrera === null) {
    no_encontrado('Carrera no válida.');
}

// Un editor solo trabaja sobre su carrera.
requerir_carrera($carreraId);

$ficha = car_ficha_de_carrera($carreraId);

// El editor solo en borrador; la coordinación solo en las fichas enviadas a revisión.
if (!car_puede_editar($ficha !== null ? $ficha['estado'] : 'borrador')) {
    mensaje('alerta', $ficha === null
        ? 'El editor todavía no ha creado esta ficha.'
        : 'La ficha está en «' . CAR_ESTADOS[$ficha['estado']] . '»: no puedes editarla ahora.');
    redirigir(car_url_inicio());
}

$datos = [
    'resumen'       => $ficha['resumen']       ?? '',
    'perfil_egreso' => $ficha['perfil_egreso'] ?? '',
    'campo_laboral' => $ficha['campo_laboral'] ?? '',
    'video_url'     => $ficha['video_url']     ?? '',
];
$errores = [];
// De dónde sale el video: un enlace o un archivo de la computadora.
$videoOrigen = !empty($ficha['video_archivo']) ? 'archivo' : 'url';

car_revisar_tamano_envio('ficha.php?carrera=' . $carreraId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verificar_token();

    foreach ($datos as $campo => $_) {
        $datos[$campo] = post($campo);
    }

    $videoOrigen = post('video_origen') === 'archivo' ? 'archivo' : 'url';
    $quitarVideo = !empty($_POST['quitar_video']);
    // Botón "Borrar video actual", o se eligió subir archivo: no se usa la dirección.
    if ($quitarVideo) {
        $datos['video_url'] = '';
    }

    /* --- Validación en el servidor --- */
    if ($datos['resumen'] === '') {
        $errores['resumen'] = 'El resumen es obligatorio.';
    } elseif (mb_strlen($datos['resumen']) > 1000) {
        $errores['resumen'] = 'El resumen no puede pasar de 1000 caracteres.';
    }

    if ($datos['perfil_egreso'] === '') {
        $errores['perfil_egreso'] = 'El perfil de egreso es obligatorio.';
    } elseif (mb_strlen($datos['perfil_egreso']) > 1000) {
        $errores['perfil_egreso'] = 'Máximo 1000 caracteres.';
    }

    if ($datos['campo_laboral'] === '') {
        $errores['campo_laboral'] = 'El campo laboral es obligatorio.';
    } elseif (mb_strlen($datos['campo_laboral']) > 1000) {
        $errores['campo_laboral'] = 'Máximo 1000 caracteres.';
    }

    if ($datos['video_url'] !== '') {
        if (mb_strlen($datos['video_url']) > 255
            || !preg_match('#^https?://#i', $datos['video_url'])
            || filter_var($datos['video_url'], FILTER_VALIDATE_URL) === false) {
            $errores['video_url'] = 'Escribe una dirección que empiece con http:// o https://';
        }
    }
    $datos['video_url'] = $datos['video_url'] !== '' ? $datos['video_url'] : null;

    /* --- Portada (opcional). Solo se guarda si lo demás es válido --- */
    $nuevaPortada = null;
    $quitarPortada = !empty($_POST['quitar_portada']);
    if (!$errores && !empty($_FILES['portada']['name'])) {
        try {
            $nuevaPortada = guardar_archivo($_FILES['portada'], CARPETA_SUBIDAS, SOLO_IMAGEN, 2);
        } catch (RuntimeException $e) {
            $errores['portada'] = $e->getMessage();
        }
    }

    /* --- Fondo de la primera vista (opcional) --- */
    $nuevoFondo = null;
    $quitarFondo = !empty($_POST['quitar_fondo']);
    if (!$errores && !empty($_FILES['fondo']['name'])) {
        try {
            $nuevoFondo = guardar_archivo($_FILES['fondo'], CARPETA_SUBIDAS, SOLO_IMAGEN, 3);
        } catch (RuntimeException $e) {
            $errores['fondo'] = $e->getMessage();
            if ($nuevaPortada !== null) {            // no dejar archivos huérfanos
                @unlink(CARPETA_SUBIDAS . '/' . $nuevaPortada);
                $nuevaPortada = null;
            }
        }
    }

    /* --- Video desde la computadora (opcional) --- */
    $nuevoVideo = null;
    if (!$errores && !$quitarVideo && $videoOrigen === 'archivo' && !empty($_FILES['video']['name'])) {
        try {
            $nuevoVideo = guardar_archivo($_FILES['video'], CARPETA_SUBIDAS, SOLO_VIDEO, CAR_VIDEO_MAX_MB);
        } catch (RuntimeException $e) {
            $errores['video'] = $e->getMessage();
            foreach ([$nuevaPortada, $nuevoFondo] as $huerfano) {   // no dejar archivos sueltos
                if ($huerfano !== null) {
                    @unlink(CARPETA_SUBIDAS . '/' . $huerfano);
                }
            }
        }
    }

    /* --- Guardar --- */
    if (!$errores) {
        $uid     = (int)usuario()['id'];
        $fichaId = $ficha !== null ? (int)$ficha['id'] : car_asegurar_ficha($carreraId, $uid);

        // Enlace o archivo, nunca los dos. Si se eligió "archivo" sin elegir uno nuevo,
        // se conserva lo que ya había.
        $archivoAnterior = $ficha['video_archivo'] ?? null;
        $archivoFinal    = $archivoAnterior;
        if ($quitarVideo) {
            $archivoFinal = null;
        } elseif ($videoOrigen === 'archivo') {
            if ($nuevoVideo !== null) {
                $archivoFinal = $nuevoVideo;
                $datos['video_url'] = null;
            } else {
                $datos['video_url'] = $archivoAnterior ? null : ($ficha['video_url'] ?? null);
            }
        } else {
            // Con enlace: el archivo anterior se quita solo si se escribió una dirección.
            $archivoFinal = $datos['video_url'] !== null ? null : $archivoAnterior;
        }

        // Qué cambió, para el historial de la coordinación.
        $cambios = [];
        foreach (['resumen' => 'resumen', 'perfil_egreso' => 'perfil de egreso', 'campo_laboral' => 'campo laboral'] as $campo => $nombre) {
            if (str_replace("\r\n", "\n", trim((string)($ficha[$campo] ?? ''))) !== str_replace("\r\n", "\n", (string)$datos[$campo])) {
                $cambios[] = $nombre;
            }
        }
        if ((string)($ficha['video_url'] ?? '') !== (string)$datos['video_url'] || $archivoFinal !== $archivoAnterior) {
            $cambios[] = 'video';
        }
        if ($nuevaPortada !== null || ($quitarPortada && !empty($ficha['imagen_portada']))) {
            $cambios[] = 'imagen de portada';
        }
        if ($nuevoFondo !== null || ($quitarFondo && !empty($ficha['imagen_fondo']))) {
            $cambios[] = 'imagen de fondo';
        }

        car_actualizar_ficha($fichaId, $datos, $uid);
        if ($archivoFinal !== $archivoAnterior) {
            car_guardar_video_archivo($fichaId, $archivoFinal);
            car_borrar_archivo(CARPETA_SUBIDAS, $archivoAnterior);
        }
        if ($ficha === null) {
            car_anotar($fichaId, 'Creó la ficha.');
        } elseif ($cambios) {
            car_anotar($fichaId, 'Guardó la ficha: ' . implode(', ', $cambios) . '.');
        }

        if ($nuevaPortada !== null) {
            car_guardar_portada($fichaId, $nuevaPortada);
            if (!empty($ficha['imagen_portada'])) {
                car_borrar_archivo(CARPETA_SUBIDAS, $ficha['imagen_portada']);
            }
        } elseif ($quitarPortada && !empty($ficha['imagen_portada'])) {
            car_guardar_portada($fichaId, null);
            car_borrar_archivo(CARPETA_SUBIDAS, $ficha['imagen_portada']);
        }

        if ($nuevoFondo !== null) {
            car_guardar_fondo($fichaId, $nuevoFondo);
            if (!empty($ficha['imagen_fondo'])) {
                car_borrar_archivo(CARPETA_SUBIDAS, $ficha['imagen_fondo']);
            }
        } elseif ($quitarFondo && !empty($ficha['imagen_fondo'])) {
            car_guardar_fondo($fichaId, null);
            car_borrar_archivo(CARPETA_SUBIDAS, $ficha['imagen_fondo']);
        }

        mensaje('exito', 'Ficha guardada.');
        redirigir('ficha.php?carrera=' . $carreraId);   // POST-Redirect-GET
    }
}

cabecera('Editar ficha', $carrera['area'] ?? '', '../css/modulo.css');
?>

<section class="contenedor seccion">

<nav aria-label="Ruta">
    <ol class="migas">
    <li><a href="<?= RUTA_BASE ?>/panel.php">Panel</a></li>
    <li><a href="<?= e(car_url_inicio()) ?>">Carreras</a></li>
    <li>Ficha</li>
</ol>
</nav>

<h1>Ficha de <?= e($carrera['nombre']) ?></h1>

<?php pintar_mensajes(); ?>

<?php if ($ficha !== null) { car_menu_ficha($ficha, 'ficha'); } ?>

<?php if ($errores): ?>
    <div class="alerta alerta--error" role="alert">
    <p><span class="alerta__titulo">Revisa los datos.</span>
        Hay <?= count($errores) ?> campo<?= count($errores) === 1 ? '' : 's' ?> con problemas.</p>
    </div>
<?php endif; ?>

<form class="formulario" method="POST" action="" enctype="multipart/form-data">
    <?= campo_token() ?>

    <fieldset class="grupo-campos">
    <legend class="grupo-campos__titulo">Contenido de la ficha</legend>

    <div class="campo <?= isset($errores['resumen']) ? 'campo--invalido' : '' ?>">
        <label class="campo__etiqueta" for="resumen">Resumen *</label>
        <textarea class="campo__control" id="resumen" name="resumen" rows="3"
                maxlength="1000" required><?= e($datos['resumen']) ?></textarea>
        <small class="campo__ayuda">Se muestra en la tarjeta del índice. Máximo 1000 caracteres.</small>
        <?php if (isset($errores['resumen'])): ?><small class="campo__error"><?= e($errores['resumen']) ?></small><?php endif; ?>
    </div>

    <div class="campo <?= isset($errores['perfil_egreso']) ? 'campo--invalido' : '' ?>">
        <label class="campo__etiqueta" for="perfil_egreso">Perfil de egreso *</label>
        <textarea class="campo__control" id="perfil_egreso" name="perfil_egreso" rows="5"
                maxlength="1000" required><?= e($datos['perfil_egreso']) ?></textarea>
        <?php if (isset($errores['perfil_egreso'])): ?><small class="campo__error"><?= e($errores['perfil_egreso']) ?></small><?php endif; ?>
    </div>

    <div class="campo <?= isset($errores['campo_laboral']) ? 'campo--invalido' : '' ?>">
        <label class="campo__etiqueta" for="campo_laboral">Campo laboral *</label>
        <textarea class="campo__control" id="campo_laboral" name="campo_laboral" rows="5"
                maxlength="1000" required><?= e($datos['campo_laboral']) ?></textarea>
        <?php if (isset($errores['campo_laboral'])): ?><small class="campo__error"><?= e($errores['campo_laboral']) ?></small><?php endif; ?>
    </div>

    <?php
      $archivoVideo = (string)($ficha['video_archivo'] ?? '');
      $embed = $videoOrigen === 'url' ? car_video_embed((string)$datos['video_url']) : null;
    ?>
    <div class="campo <?= isset($errores['video_url']) || isset($errores['video']) ? 'campo--invalido' : '' ?>">
        <span class="campo__etiqueta">Video de la carrera</span>
        <div class="car-origen" role="radiogroup" aria-label="De dónde sale el video">
            <label><input type="radio" name="video_origen" value="url" <?= $videoOrigen === 'url' ? 'checked' : '' ?>> Poner una dirección (URL)</label>
            <label><input type="radio" name="video_origen" value="archivo" <?= $videoOrigen === 'archivo' ? 'checked' : '' ?>> Subir desde mi computadora</label>
        </div>

        <?php if (!empty($ficha['video_url']) || $archivoVideo !== ''): ?>
        <div class="fila" style="margin-bottom: var(--e3);">
            <button class="boton boton--peligro boton--pequeno" type="submit"
                    name="quitar_video" value="1" formnovalidate
                    data-confirmar="¿Quitar el video de la ficha? Se elimina al instante."
                    data-confirmar-boton="Quitar video" data-confirmar-tipo="peligro">
                Borrar video actual
            </button>
        </div>
        <?php endif; ?>

        <div data-origen="url">
            <div id="vista-video" class="car-vista-video" <?= $embed ? '' : 'hidden' ?>>
            <?php if ($embed && $embed['tipo'] === 'iframe'): ?>
                <iframe src="<?= e($embed['src']) ?>" title="Vista previa del video" loading="lazy"
                        allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
            <?php elseif ($embed): ?>
                <video src="<?= e($embed['src']) ?>" controls preload="metadata"></video>
            <?php endif; ?>
            </div>
            <label class="solo-lectores" for="video_url">Dirección del video</label>
            <input class="campo__control" type="url" id="video_url" name="video_url"
                value="<?= e((string)$datos['video_url']) ?>" maxlength="255" placeholder="https://"
                data-vista-video="vista-video">
            <small class="campo__ayuda">Enlace de YouTube, Vimeo o un archivo .mp4. La vista previa se actualiza al escribir.</small>
        </div>

        <div data-origen="archivo">
            <video id="vista-video-archivo" class="car-vista-previa car-vista-previa--corta" controls preload="metadata"
                   src="<?= $archivoVideo !== '' ? '../uploads/' . e($archivoVideo) : '' ?>"
                   <?= $archivoVideo !== '' ? '' : 'hidden' ?>></video>
            <label class="solo-lectores" for="video">Archivo de video</label>
            <input class="campo__control" type="file" id="video" name="video" accept="video/mp4"
                   data-max-video-mb="<?= CAR_VIDEO_MAX_MB ?>" data-vista-archivo="vista-video-archivo">
            <small class="campo__ayuda">Video MP4, máximo <?= CAR_VIDEO_MAX_MB ?> MB.</small>
        </div>
        <?php if (isset($errores['video_url'])): ?><small class="campo__error"><?= e($errores['video_url']) ?></small><?php endif; ?>
        <?php if (isset($errores['video'])): ?><small class="campo__error"><?= e($errores['video']) ?></small><?php endif; ?>
    </div>

    <div class="campo <?= isset($errores['portada']) ? 'campo--invalido' : '' ?>">
        <label class="campo__etiqueta" for="portada">Imagen de portada</label>
        <img id="vista-portada" class="car-vista-previa car-vista-previa--corta"
            src="<?= !empty($ficha['imagen_portada']) ? '../uploads/' . e($ficha['imagen_portada']) : '' ?>"
            alt="Vista previa de la portada" <?= empty($ficha['imagen_portada']) ? 'hidden' : '' ?>>
        <div class="fila" style="margin-bottom: var(--e3);">
            <?php if (!empty($ficha['imagen_portada'])): ?>
            <button class="boton boton--peligro boton--pequeno" type="submit"
                    name="quitar_portada" value="1" formnovalidate
                    data-confirmar="¿Borrar la imagen actual? Se elimina al instante y no se puede deshacer."
                    data-confirmar-boton="Borrar imagen" data-confirmar-tipo="peligro">
                Borrar imagen actual
            </button>
            <?php endif; ?>
            <button class="boton boton--secundario boton--pequeno" type="button"
                    id="limpiar-portada" hidden>Quitar selección</button>
        </div>
        <input class="campo__control" type="file" id="portada" name="portada"
            accept="image/jpeg,image/png,image/webp" data-vista="vista-portada" data-vista-limpiar="limpiar-portada" data-max-mb="2">
        <small class="campo__ayuda">JPG, PNG o WebP. Máximo 2 MB.</small>
        <?php if (isset($errores['portada'])): ?><small class="campo__error"><?= e($errores['portada']) ?></small><?php endif; ?>
    </div>
    <div class="campo <?= isset($errores['fondo']) ? 'campo--invalido' : '' ?>">
        <label class="campo__etiqueta" for="fondo">Imagen de fondo de la primera vista</label>
        <img id="vista-fondo" class="car-vista-previa"
            src="<?= !empty($ficha['imagen_fondo']) ? '../uploads/' . e($ficha['imagen_fondo']) : '' ?>"
            alt="Vista previa del fondo" <?= empty($ficha['imagen_fondo']) ? 'hidden' : '' ?>>
        <div class="fila" style="margin-bottom: var(--e3);">
            <?php if (!empty($ficha['imagen_fondo'])): ?>
            <button class="boton boton--peligro boton--pequeno" type="submit"
                    name="quitar_fondo" value="1" formnovalidate
                    data-confirmar="¿Borrar la imagen actual? Se elimina al instante y no se puede deshacer."
                    data-confirmar-boton="Borrar imagen" data-confirmar-tipo="peligro">
                Borrar imagen actual
            </button>
            <?php endif; ?>
            <button class="boton boton--secundario boton--pequeno" type="button"
                    id="limpiar-fondo" hidden>Quitar selección</button>
        </div>
        <input class="campo__control" type="file" id="fondo" name="fondo"
            accept="image/jpeg,image/png,image/webp" data-vista="vista-fondo" data-vista-limpiar="limpiar-fondo" data-max-mb="3">
        <small class="campo__ayuda">Es el fondo del encabezado de la ficha. Se recomienda una foto horizontal. JPG, PNG o WebP. Máximo 3 MB.</small>
        <?php if (isset($errores['fondo'])): ?><small class="campo__error"><?= e($errores['fondo']) ?></small><?php endif; ?>
    </div>
    </fieldset>

    <div class="fila">
    <button class="boton boton--primario" type="submit">Guardar</button>
    <a class="boton boton--secundario" href="<?= e(car_url_inicio()) ?>">Volver</a>
    </div>
</form>

</section>

<script src="../js/confirmar.js"></script>
<script src="../js/peso.js"></script>
<script src="../js/video-origen.js"></script>
<script src="../js/validar.js"></script>
<script src="../js/vista-previa.js"></script>
<script src="../js/vista-video.js"></script>
<?php
pie();
