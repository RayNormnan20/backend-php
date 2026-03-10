<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Favorite;
use App\Models\Product;

class FavoriteController extends Controller
{
    private $favoriteModel;
    private $productModel;

    public function __construct()
    {
        $this->favoriteModel = new Favorite();
        $this->productModel = new Product();
    }

    public function index()
    {
        $userData = $this->requireAuth();
        // Use Product model to get full details (images, brand, category)
        $favorites = $this->productModel->findFavoritesByUserId($userData['id']);
        return $this->jsonResponse($favorites);
    }

    public function check($params)
    {
        $userData = $this->requireAuth();
        $productId = $params['id'] ?? null;
        
        if (!$productId) {
            return $this->jsonResponse(['message' => 'ID requerido'], 400);
        }

        $exists = $this->favoriteModel->check($userData['id'], $productId);
        return $this->jsonResponse(['isFavorite' => $exists]);
    }

    public function add()
    {
        $userData = $this->requireAuth();
        $data = $this->getJsonInput();

        $productId = $data['producto_id'] ?? null;
        if (!$productId) {
            return $this->jsonResponse(['message' => 'Producto ID requerido'], 400);
        }

        // Check if product exists
        $product = $this->productModel->find($productId);
        if (!$product) {
            return $this->jsonResponse(['message' => 'Producto no encontrado'], 404);
        }

        // Check if already favorited
        if ($this->favoriteModel->check($userData['id'], $productId)) {
            return $this->jsonResponse(['message' => 'El producto ya está en favoritos'], 400);
        }

        if ($this->favoriteModel->add($userData['id'], $productId)) {
            return $this->jsonResponse(['message' => 'Producto añadido a favoritos'], 201);
        }

        return $this->jsonResponse(['message' => 'Error al añadir favorito'], 500);
    }

    public function remove($params)
    {
        $userData = $this->requireAuth();
        $productId = $params['id'] ?? null;

        if (!$productId) {
            return $this->jsonResponse(['message' => 'Producto ID requerido'], 400);
        }

        if ($this->favoriteModel->remove($userData['id'], $productId)) {
            return $this->jsonResponse(['message' => 'Producto eliminado de favoritos']);
        }

        return $this->jsonResponse(['message' => 'El producto no estaba en favoritos'], 404);
    }
}
