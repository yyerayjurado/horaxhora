<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Dao\PerfilDao;
use Twig\Environment;

class PerfilController
{
    private PerfilDao $dao;

    public function __construct(private Environment $twig)
    {
        $this->dao = new PerfilDao();
    }

    // * GET /perfil: muestra los datos, las ofertas y la valoración del usuario
    public function mostrar(string $mensaje = '', string $error = ''): void
    {
        if (!isset($_SESSION['usuario'])) {
            header('Location: /login');
            exit();
        }

        $idUsuario = (int) $_SESSION['usuario']['id'];
        $valoracion = $this->dao->obtenerValoracion($idUsuario);

        echo $this->twig->render('pages/perfil.html.twig', [
            'pagina_actual'      => 'perfil',
            'usuario'            => $this->dao->obtenerUsuario($idUsuario),
            'ofertas'            => $this->dao->obtenerOfertas($idUsuario),
            'servicios'          => $this->dao->obtenerServiciosDisponibles($idUsuario),
            'media_valoracion'   => (float) ($valoracion['media'] ?? 0),
            'total_valoraciones' => (int) ($valoracion['total'] ?? 0),
            'mensaje'            => $mensaje,
            'error'              => $error,
        ]);
    }

    // * POST /perfil/actualizar: guarda los datos personales
    public function actualizar(): void
    {
        if (!isset($_SESSION['usuario'])) {
            header('Location: /login');
            exit();
        }

        $idUsuario = (int) $_SESSION['usuario']['id'];
        $nombre    = trim($_POST['nombre'] ?? '');
        $apellidos = trim($_POST['apellidos'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $telefono  = trim($_POST['telefono'] ?? '');

        if ($nombre === '' || $apellidos === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->mostrar('', 'Revisa los datos: nombre, apellidos y un email válido son obligatorios');
            return;
        }

        if ($this->dao->actualizarUsuario($idUsuario, $nombre, $apellidos, $email, $telefono)) {
            // * Refrescamos la sesión para que el header muestre el nombre nuevo
            $_SESSION['usuario']['nombre'] = $nombre;
            $this->mostrar('Datos actualizados correctamente');
        } else {
            $this->mostrar('', 'No se han podido guardar los cambios (¿email ya en uso?)');
        }
    }

    // * POST /perfil/foto: sube o cambia la foto de perfil
    public function subirFoto(): void
    {
        if (!isset($_SESSION['usuario'])) {
            header('Location: /login');
            exit();
        }

        $idUsuario = (int) $_SESSION['usuario']['id'];
        $archivo = $_FILES['foto'] ?? null;

        // ! Si el archivo supera post_max_size, PHP descarta el formulario entero y $_FILES llega vacío
        if ($archivo === null && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->mostrar('', 'La foto pesa demasiado (máximo 15 MB)');
            return;
        }

        // ! UPLOAD_ERR_OK: el archivo ha llegado entero (si pesa más de lo que deja PHP, llega con error)
        if ($archivo === null || $archivo['error'] !== UPLOAD_ERR_OK) {
            $this->mostrar('', 'No se ha podido subir la foto. Elige una imagen de 15 MB como máximo');
            return;
        }

        if ($archivo['size'] > 15 * 1024 * 1024) {
            $this->mostrar('', 'La foto pesa demasiado (máximo 15 MB)');
            return;
        }

        // ! El tipo se mira en el contenido del archivo, no en su nombre (el nombre se puede falsear)
        $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $tipo = mime_content_type($archivo['tmp_name']);

        if (!isset($tipos[$tipo])) {
            $this->mostrar('', 'Solo se admiten fotos JPG, PNG o WEBP');
            return;
        }

        // * Nombre nuevo con el id y la hora: no se pisan entre usuarios y el navegador no enseña la vieja
        $nombre = 'usuario-' . $idUsuario . '-' . time() . '.' . $tipos[$tipo];
        $carpeta = __DIR__ . '/../../public/uploads/perfiles/';

        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }

        if (!move_uploaded_file($archivo['tmp_name'], $carpeta . $nombre)) {
            $this->mostrar('', 'No se ha podido guardar la foto');
            return;
        }

        $fotoVieja = $this->dao->obtenerUsuario($idUsuario)['foto'] ?? null;

        if ($this->dao->actualizarFoto($idUsuario, $nombre)) {
            // * Borramos la foto anterior para no llenar la carpeta
            if ($fotoVieja && is_file($carpeta . $fotoVieja)) {
                unlink($carpeta . $fotoVieja);
            }
            $this->mostrar('Foto de perfil actualizada');
        } else {
            unlink($carpeta . $nombre);
            $this->mostrar('', 'No se ha podido guardar la foto');
        }
    }
}
