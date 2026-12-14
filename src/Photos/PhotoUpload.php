<?php

namespace App\Photos;

use Framework\Upload;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Saves the gallery's photos outside the web root (storage/photos), so they're only served by PhotoFileAction,
 * to visitors who gave the password
 */
class PhotoUpload extends Upload
{
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    protected $path = __DIR__ . '/../../storage/photos';

    // Strip EXIF metadata (including GPS) losslessly for upright JPEGs while keeping full-resolution originals.
    protected bool $stripExif = true;

    protected $maxSize = null;

    protected $widths = [480, 960, 1600];

    protected int $copyQuality = 85;

    public function getPath() : string
    {
        return $this->path;
    }

    public function getWidths() : array
    {
        return $this->widths;
    }

    /**
     * Saves the photo and its smaller copies
     * @return array|null [filename, width, height], or null if the file isn't a photo
     */
    public function uploadPhoto(UploadedFileInterface $file) : ?array
    {
        $extension = strtolower(pathinfo($file->getClientFilename() ?? '', PATHINFO_EXTENSION));
        if ($file->getError() !== UPLOAD_ERR_OK || !in_array($extension, self::EXTENSIONS)) {
            return null;
        }
        // What the file really is, before anything reads it as a photo
        $size = @getimagesize($file->getStream()->getMetadata('uri'));
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP])) {
            return null;
        }
        $filename = $this->upload($file);
        if ($filename === null) {
            return null;
        }
        $path = $this->path . '/' . $filename;
        [$width, $height] = getimagesize($path);
        return [$filename, $width, $height];
    }

    /**
     * A random name: the visitor's file name can say who's on the photo, and it can't be guessed
     */
    protected function getFilename(UploadedFileInterface $file) : string
    {
        $extension = strtolower(pathinfo($file->getClientFilename(), PATHINFO_EXTENSION));
        return bin2hex(random_bytes(8)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    }
}
