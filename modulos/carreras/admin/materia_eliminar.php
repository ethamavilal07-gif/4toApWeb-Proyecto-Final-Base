<?php
/**
 * CAR · Baja de una materia. Solo POST, con token y permisos.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../nucleo/comun.php';

requerir_rol('editor', 'coordinacion');

require_once __DIR__ . '/../includes/consultas.php';
require_once __DIR__ . '/../includes/panel.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido.');
}

verificar_token();

$id      = entero(post('id'));
$materia = $id !== null ? car_materia_obtener($id) : null;

if ($materia === null) {
    mensaje('error', 'La materia ya no existe.');
    redirigir(car_url_inicio());
}

$ficha   = car_ficha_autorizada((int)$materia['ficha_id']);
$destino = 'materias.php?ficha=' . (int)$ficha['id'];

if (!car_puede_editar($ficha['estado'])) {
    mensaje('error', 'No puedes modificar esta ficha en su estado actual.');
    redirigir($destino);
}

car_materia_eliminar((int)$materia['id']);
car_anotar((int)$ficha['id'], "Eliminó la materia «{$materia['nombre']}».");
mensaje('exito', 'Materia eliminada.');
redirigir($destino);