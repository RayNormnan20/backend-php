<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Setting;
use App\Core\Uploader;

class SettingController extends Controller
{
    private $settingModel;

    public function __construct()
    {
        $this->settingModel = new Setting();
    }

    public function index()
    {
        try {
            $settings = $this->settingModel->findAll();
            $settingsMap = [];
            
            foreach ($settings as $setting) {
                $settingsMap[$setting['clave']] = $setting['valor'];
            }
            
            return $this->jsonResponse($settingsMap);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al obtener configuraciones', 'error' => $e->getMessage()], 500);
        }
    }

    public function update()
    {
        $this->requirePermission('GESTIONAR_CONFIGURACION');
        
        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        try {
            foreach ($data as $key => $value) {
                // Skip if value is array or object, settings are usually simple strings
                if (is_array($value) || is_object($value)) continue;

                $existing = $this->settingModel->findByClave($key);
                
                if ($existing) {
                    $this->settingModel->update($existing['id_config'], ['valor' => $value]);
                } else {
                    $this->settingModel->create([
                        'clave' => $key,
                        'valor' => $value
                    ]);
                }
            }
            
            return $this->jsonResponse(['message' => 'Configuraciones actualizadas correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar configuraciones', 'error' => $e->getMessage()], 500);
        }
    }

    public function uploadQr()
    {
        $this->requirePermission('GESTIONAR_CONFIGURACION');
        
        if (!isset($_FILES['image'])) {
             return $this->jsonResponse(['message' => 'No se ha subido ninguna imagen'], 400);
        }

        try {
            $url = Uploader::upload($_FILES['image'], 'settings');
            
            if (!$url) {
                return $this->jsonResponse(['message' => 'Error al subir imagen'], 500);
            }

            // Update setting
            $existing = $this->settingModel->findByClave('yape_qr');
            if ($existing) {
                // Delete old QR
                if (!empty($existing['valor'])) {
                    Uploader::delete($existing['valor']);
                }
                $this->settingModel->update($existing['id_config'], ['valor' => $url]);
            } else {
                $this->settingModel->create([
                    'clave' => 'yape_qr',
                    'valor' => $url
                ]);
            }

            return $this->jsonResponse(['url' => $url, 'message' => 'QR actualizado correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al subir imagen', 'error' => $e->getMessage()], 500);
        }
    }
}
