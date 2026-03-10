<?php

namespace App\Core;

class Uploader
{
    /**
     * Upload a file
     *
     * @param array $file The $_FILES['fieldname'] array
     * @param string $destinationFolder Relative path inside public/uploads/
     * @return string|false The public URL path of the uploaded file or false on failure
     */
    public static function upload($file, $destinationFolder = '')
    {
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            return false;
        }

        $targetDir = __DIR__ . '/../../public/uploads/' . $destinationFolder;

        // Ensure directory exists
        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        // Generate unique filename to avoid collisions
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid() . '_' . time() . '.' . $extension;
        $targetFile = $targetDir . '/' . $filename;

        if (move_uploaded_file($file['tmp_name'], $targetFile)) {
            // Return path relative to public root
            $path = '/uploads/';
            if ($destinationFolder) {
                $path .= $destinationFolder . '/';
            }
            return $path . $filename;
        }

        return false;
    }

    /**
     * Delete a file
     *
     * @param string $path The relative path to the file (e.g. /uploads/categories/image.jpg)
     * @return bool True if deleted or didn't exist, false on error
     */
    public static function delete($path)
    {
        if (empty($path)) return true;

        // Prevent directory traversal
        $path = str_replace('..', '', $path);

        // Check if it's a local path (starts with /uploads/)
        if (strpos($path, '/uploads/') !== 0) {
            return true; // External URL or invalid path, ignore
        }

        $fullPath = __DIR__ . '/../../public' . $path;

        if (file_exists($fullPath)) {
            return unlink($fullPath);
        }

        return true;
    }
}
