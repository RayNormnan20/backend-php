<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\PaymentMethod;
use App\Core\Uploader;

class PaymentMethodController extends Controller
{
    private $paymentMethodModel;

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

    public function __construct()
    {
        $this->paymentMethodModel = new PaymentMethod();
    }

    public function index()
    {
        // Get query parameters directly from $_GET since router doesn't parse query strings into params
        $includeInactive = $_GET['includeInactive'] ?? 'false';

        if ($includeInactive === 'true') {
            $this->requirePermission(['VER_METODOS_PAGO', 'GESTIONAR_METODOS_PAGO', 'GESTIONAR_CONFIGURACION']);
            $methods = $this->paymentMethodModel->findAll();
        } else {
            $methods = $this->paymentMethodModel->findAll(['activo' => 1]);
        }

        return $this->jsonResponse($methods);
    }

    public function show($params)
    {
        $id = $params['id'] ?? null;
        if (!$id) {
            return $this->jsonResponse(['message' => 'ID required'], 400);
        }

        $method = $this->paymentMethodModel->find($id);

        if (!$method) {
            return $this->jsonResponse(['message' => 'Método de pago no encontrado'], 404);
        }

        return $this->jsonResponse($method);
    }

    public function create()
    {
        $this->requirePermission('GESTIONAR_METODOS_PAGO');
        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        if (empty($data['nombre'])) {
            return $this->jsonResponse(['message' => 'El nombre es obligatorio'], 400);
        }

        try {
            $imageUrl = $data['imagen_url'] ?? null;
            if (isset($_FILES['image'])) {
                $imageUrl = Uploader::upload($_FILES['image'], 'payment-methods');
            }

            $id = $this->paymentMethodModel->create([
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'instrucciones' => $data['instrucciones'] ?? null,
                'imagen_url' => $imageUrl,
                'activo' => isset($data['activo']) ? $this->toBoolInt($data['activo']) : 1,
                'requiere_comprobante' => isset($data['requiere_comprobante']) ? $this->toBoolInt($data['requiere_comprobante']) : 0
            ]);

            return $this->jsonResponse($this->paymentMethodModel->find($id), 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear método de pago: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('GESTIONAR_METODOS_PAGO');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $method = $this->paymentMethodModel->find($id);
        if (!$method) return $this->jsonResponse(['message' => 'Método de pago no encontrado'], 404);

        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        try {
            $updateData = [];
            if (isset($data['nombre'])) $updateData['nombre'] = $data['nombre'];
            if (isset($data['descripcion'])) $updateData['descripcion'] = $data['descripcion'];
            if (isset($data['instrucciones'])) $updateData['instrucciones'] = $data['instrucciones'];
            if (isset($data['activo'])) $updateData['activo'] = $this->toBoolInt($data['activo']);
            if (isset($data['requiere_comprobante'])) $updateData['requiere_comprobante'] = $this->toBoolInt($data['requiere_comprobante']);

            if (isset($_FILES['image'])) {
                $imageUrl = Uploader::upload($_FILES['image'], 'payment-methods');
                if ($imageUrl) {
                    // Delete old image
                    if (!empty($method['imagen_url'])) {
                        Uploader::delete($method['imagen_url']);
                    }
                    $updateData['imagen_url'] = $imageUrl;
                }
            } elseif (isset($data['imagen_url'])) {
                $updateData['imagen_url'] = $data['imagen_url'];
            }

            if (!empty($updateData)) {
                $this->paymentMethodModel->update($id, $updateData);
            }

            return $this->jsonResponse($this->paymentMethodModel->find($id));
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar método de pago: ' . $e->getMessage()], 500);
        }
    }

    public function uploadImage($params)
    {
        $this->requirePermission('GESTIONAR_METODOS_PAGO');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        if (!isset($_FILES['image'])) {
            return $this->jsonResponse(['message' => 'No se ha subido ninguna imagen'], 400);
        }

        try {
            $url = Uploader::upload($_FILES['image'], 'payment-methods');
            if (!$url) {
                return $this->jsonResponse(['message' => 'Error al subir imagen'], 500);
            }

            // Delete old image
            $method = $this->paymentMethodModel->find($id);
            if (!empty($method['imagen_url'])) {
                Uploader::delete($method['imagen_url']);
            }

            $this->paymentMethodModel->update($id, ['imagen_url' => $url]);

            // Re-fetch to return full object
            $method = $this->paymentMethodModel->find($id);
            return $this->jsonResponse(['message' => 'Imagen actualizada', 'url' => $url, 'method' => $method]);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al subir imagen: ' . $e->getMessage()], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_METODO_PAGO');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $method = $this->paymentMethodModel->find($id);
        if (!$method) return $this->jsonResponse(['message' => 'Método de pago no encontrado'], 404);

        try {
            // Soft delete
            $this->paymentMethodModel->update($id, ['activo' => 0]);
            return $this->jsonResponse(['message' => 'Método de pago desactivado']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar método de pago: ' . $e->getMessage()], 500);
        }
    }
}
