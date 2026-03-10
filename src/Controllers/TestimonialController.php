<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Testimonial;
use App\Core\Uploader;

class TestimonialController extends Controller
{
    private $testimonialModel;
    private static $columnsCache = [];

    private function toBoolInt($value): int
    {
        if (is_bool($value)) return $value ? 1 : 0;
        if (is_int($value)) return $value ? 1 : 0;
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if ($v === 'true' || $v === '1' || $v === 'yes' || $v === 'on') return 1;
            if ($v === 'false' || $v === '0' || $v === 'no' || $v === 'off' || $v === '') return 0;
        }
        return $value ? 1 : 0;
    }

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function __construct()
    {
        $this->testimonialModel = new Testimonial();
    }

    public function index()
    {
        // Handle activeOnly query param
        $activeOnly = $_GET['activeOnly'] ?? 'false';

        if ($activeOnly === 'true') {
             $testimonials = $this->testimonialModel->findAll(['activo' => 1]);
        } else {
             $testimonials = $this->testimonialModel->findAll();
        }

        usort($testimonials, function ($a, $b) {
            $at = isset($a['created_at']) ? strtotime((string)$a['created_at']) : 0;
            $bt = isset($b['created_at']) ? strtotime((string)$b['created_at']) : 0;
            if ($at !== $bt) return $bt <=> $at;
            $ai = (int)($a['id'] ?? 0);
            $bi = (int)($b['id'] ?? 0);
            return $bi <=> $ai;
        });

        return $this->jsonResponse($testimonials);
    }

    public function show($params)
    {
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $testimonial = $this->testimonialModel->find($id);
        if (!$testimonial) return $this->jsonResponse(['message' => 'Testimonio no encontrado'], 404);

        return $this->jsonResponse($testimonial);
    }

    public function create()
    {
        $this->requirePermission('GESTIONAR_TESTIMONIOS');
        $data = $this->getJsonInput();

        // Handle multipart/form-data for direct creation with image
        if (empty($data)) {
            $data = $_POST;
        }

        try {
            $imageUrl = $data['imagen_url'] ?? null;

            // If file uploaded directly in create
            if (isset($_FILES['image'])) {
                $imageUrl = Uploader::upload($_FILES['image'], 'testimonials');
            }

            if (!$imageUrl) {
                 return $this->jsonResponse(['message' => 'La imagen es obligatoria'], 400);
            }

            $insert = [
                'mensaje' => $data['mensaje'] ?? null,
                'imagen_url' => $imageUrl,
                'activo' => isset($data['activo']) ? $this->toBoolInt($data['activo']) : 1
            ];

            $now = date('Y-m-d H:i:s');
            if ($this->tableHasColumn('testimonios', 'created_at')) {
                $insert['created_at'] = $now;
            }
            if ($this->tableHasColumn('testimonios', 'updated_at')) {
                $insert['updated_at'] = $now;
            }

            $id = $this->testimonialModel->create($insert);

            $testimonial = $this->testimonialModel->find($id);
            return $this->jsonResponse($testimonial, 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear testimonio: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('GESTIONAR_TESTIMONIOS');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $testimonial = $this->testimonialModel->find($id);
        if (!$testimonial) return $this->jsonResponse(['message' => 'Testimonio no encontrado'], 404);

        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        try {
            $updateData = [];
            if (isset($data['mensaje'])) $updateData['mensaje'] = $data['mensaje'];
            if (isset($data['activo'])) {
                $updateData['activo'] = $this->toBoolInt($data['activo']);
            }

            if (isset($_FILES['image'])) {
                $imageUrl = Uploader::upload($_FILES['image'], 'testimonials');
                if ($imageUrl) {
                    $updateData['imagen_url'] = $imageUrl;
                    // Delete old image
                    if (!empty($testimonial['imagen_url'])) {
                        Uploader::delete($testimonial['imagen_url']);
                    }
                }
            } elseif (isset($data['imagen_url']) && !empty($data['imagen_url'])) {
                 $updateData['imagen_url'] = $data['imagen_url'];
            }

            if (!empty($updateData)) {
                if ($this->tableHasColumn('testimonios', 'updated_at')) {
                    $updateData['updated_at'] = date('Y-m-d H:i:s');
                }
                $this->testimonialModel->update($id, $updateData);
            }

            $testimonial = $this->testimonialModel->find($id);
            return $this->jsonResponse($testimonial);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar testimonio: ' . $e->getMessage()], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_TESTIMONIO');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $testimonial = $this->testimonialModel->find($id);
        if (!$testimonial) return $this->jsonResponse(['message' => 'Testimonio no encontrado'], 404);

        try {
            // Delete image
            if (!empty($testimonial['imagen_url'])) {
                Uploader::delete($testimonial['imagen_url']);
            }
            
            $this->testimonialModel->delete($id);
            return $this->jsonResponse(['message' => 'Testimonio eliminado correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar testimonio: ' . $e->getMessage()], 500);
        }
    }

    public function uploadImage()
    {
        $this->requirePermission('GESTIONAR_TESTIMONIOS');

        if (!isset($_FILES['image'])) {
            return $this->jsonResponse(['message' => 'No se ha subido ninguna imagen'], 400);
        }

        $url = Uploader::upload($_FILES['image'], 'testimonials');

        if ($url) {
            return $this->jsonResponse(['url' => $url, 'message' => 'Imagen subida correctamente']);
        }

        return $this->jsonResponse(['message' => 'Error al subir imagen'], 500);
    }
}
