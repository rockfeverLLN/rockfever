<?php
/**.
 * User: Nicolas van de Walle
 * Date: 22-Aug-18
 * Time: 18:18
 */

namespace App\Main;

use Framework\Upload;
use Psr\Http\Message\UploadedFileInterface;

class AboutUpload extends Upload
{
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    protected $path = __DIR__ . '/../../www/images/about';

    protected $maxSize = 1600;

    protected $widths = [320, 640, 800, 960, 1280];

    private ?string $customName = null;

    /**
     * Only images: the files land in the web root, where a .php file would run
     */
    public function upload(UploadedFileInterface $file, ?string $oldFile = null, ?string $name = null) : ?string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return null;
        }
        $extension = strtolower(pathinfo($file->getClientFilename() ?? '', PATHINFO_EXTENSION));
        $size = @getimagesize($file->getStream()->getMetadata('uri'));
        if (!in_array($extension, self::EXTENSIONS, true)
            || !$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return null;
        }
        $this->customName = $name;
        try {
            return parent::upload($file, $oldFile);
        } finally {
            $this->customName = null;
        }
    }

    /**
     * Clean, URL-safe filename: lowercase ASCII slug with normalized extension (.jpeg => .jpg).
     * Generic phone/WhatsApp/Facebook filenames get a short random slug unless a custom name was given.
     */
    protected function getFilename(UploadedFileInterface $file) : string
    {
        $client = $file->getClientFilename() ?? '';
        $extension = strtolower(pathinfo($client, PATHINFO_EXTENSION));
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }
        if ($this->customName !== null && trim($this->customName) !== '') {
            $base = self::slugify($this->customName, 'photo-' . bin2hex(random_bytes(4)));
        } else {
            $stem = pathinfo($client, PATHINFO_FILENAME);
            if ($stem === '' || self::isNoisyFilename($stem)) {
                $base = 'photo-' . bin2hex(random_bytes(4));
            } else {
                $base = self::slugify($stem, 'photo-' . bin2hex(random_bytes(4)));
            }
        }
        return "$base.$extension";
    }

    /**
     * True for camera, messenger, screenshot, Facebook or hash dumps that leak dates/IDs instead of describing the photo
     */
    public static function isNoisyFilename(string $stem) : bool
    {
        return (bool) preg_match(
            '/^(?:whatsapp[\s_-]*image|img[\s_-]*\d|dsc[f_]?[\s_-]*\d|pxl[\s_-]*\d|screenshot|capture|\d{6,}_\d{6,}|[0-9a-f]{16,})/i',
            trim($stem)
        );
    }

    /**
     * "Astrid d'Ursel" => "astrid-d-ursel", "Marie-Fanélie Arnaud" => "marie-fanelie-arnaud"
     */
    public static function slugify(string $text, string $fallback = 'image') : string
    {
        $text = strtr(mb_strtolower(trim($text)), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae'
        ]);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
        if (strlen($slug) > 80) {
            $slug = rtrim(substr($slug, 0, 80), '-');
        }
        return $slug !== '' ? $slug : $fallback;
    }
}
