<?php
namespace Framework;

use Psr\Http\Message\UploadedFileInterface;

class Upload
{

    /**
     * @var string
     */
    protected $path;

    protected bool $stripExif = false;

    /**
     * Uploaded images larger than this (in pixels, on either side) are scaled down. null keeps them as is
     * @var int|null
     */
    protected $maxSize = null;

    /**
     * Widths (in pixels) of the smaller JPEG copies saved in a sizes/ folder next to each image,
     * so pages can offer them in a srcset (see TextExtension::lazyImages)
     * @var int[]
     */
    protected $widths = [];

    /**
     * JPEG quality used for the resized copies in sizes/
     */
    protected int $copyQuality = 80;

    public function __construct(?string $path = null)
    {
        if ($path) {
            $this->path = $path;
        }
    }

    /**
     * @param UploadedFileInterface $file
     * @param null|string $oldFile
     * @return null|string
     */
    public function upload(UploadedFileInterface $file, ?string $oldFile = null) : ?string
    {
        if ($file->getError() === UPLOAD_ERR_OK) {
            $this->delete($oldFile);
            $targetPath = $this->addCopySuffix($this->path . '/' . $this->getFilename($file));
            $dirname = pathinfo($targetPath, PATHINFO_DIRNAME);
            if (!file_exists($dirname)) {
                mkdir($dirname, 0755, true);
            }
            $file->moveTo($targetPath);

            $this->prepareOriginal($targetPath);
            $this->generateWidths($targetPath);
            // Once the response is sent: whoever uploads doesn't wait for it, and the pages send the copies once made.
            // The full path, as the working folder can change by then
            $fullPath = realpath($targetPath) ?: $targetPath;
            Background::defer(fn () => $this->generateJxl($fullPath));

            return pathinfo($targetPath)['basename'];
        }
        return null;
    }

    /**
     * Name the file is saved under, before a _copy suffix if that name is taken
     */
    protected function getFilename(UploadedFileInterface $file) : string
    {
        return $file->getClientFilename();
    }

    private function addCopySuffix(string $targetPath) : string
    {
        if (file_exists($targetPath)) {
            return $this->addCopySuffix($this->getPathWithSuffix($targetPath, 'copy'));
        }
        return $targetPath;
    }

    public function delete(?string $oldFile = null) : void
    {
        if ($oldFile) {
            $oldFile = $this->path . '/' . $oldFile;
            $files = [$oldFile];
            foreach ($this->widths as $width) {
                $resized = self::getResizedPath($oldFile, $width);
                // And the WebP copy from before the copies were JPEG
                array_push($files, $resized, substr($resized, 0, -3) . 'webp');
            }
            // The mark of TextExtension::makeCopies: a new file of that name gets its own copies
            $files[] = dirname($oldFile) . '/sizes/' . basename($oldFile) . '.tried';
            foreach ($files as $file) {
                // With its JPEG XL copy (bin/jpeg-xl.php): left behind, it would be sent for a new file of that name
                $jxl = self::getJxlPath($file);
                // And what a conversion stopped halfway left, and the mark of an image JPEG XL doesn't make smaller
                // (saveJxl)
                foreach ([$file, $jxl, "$jxl.tmp", "$jxl.lock", self::getNoJxlPath($file)] as $path) {
                    if (file_exists($path)) {
                        unlink($path);
                    }
                }
            }
        }
    }

    /**
     * Path of the JPEG XL copy of an image, sent instead of it to the browsers that accept JPEG XL: photo.jpg =>
     * photo.jpg.jxl (see www/.htaccess and PhotoFileAction)
     */
    public static function getJxlPath(string $path) : string
    {
        return $path . '.jxl';
    }

    /**
     * Mark left next to an image whose JPEG XL copy wasn't smaller, so it isn't made again: photo.png => photo.png.nojxl
     */
    public static function getNoJxlPath(string $path) : string
    {
        return $path . '.nojxl';
    }

    /**
     * Path of the JPEG copy of an image at the given width: photo.png => sizes/photo-640.jpg
     */
    public static function getResizedPath(string $path, int $width) : string
    {
        $info = pathinfo($path);
        return $info['dirname'] . '/sizes/' . $info['filename'] . '-' . $width . '.jpg';
    }

    /**
     * Saves the JPEG copies of an image for the widths smaller than it. Existing copies are kept
     */
    public function generateWidths(string $targetPath) : void
    {
        $extension = strtolower(pathinfo($targetPath, PATHINFO_EXTENSION));
        if (!$this->widths || !in_array($extension, ['jpg', 'jpeg', 'png', 'webp'])) {
            return;
        }
        [$width, $height] = getimagesize($targetPath) ?: [0, 0];
        // The width can turn out to be the height once the photo is rotated upright
        $missing = array_filter($this->widths, function ($size) use ($targetPath, $width, $height) {
            return $size < max($width, $height) && !file_exists(self::getResizedPath($targetPath, $size));
        });
        if (!$missing || $width * $height * 6 > 400 * 1024 * 1024) {
            return;
        }
        ini_set('memory_limit', '512M');
        try {
            $image = $this->readUpright($targetPath);
            $width = imagesx($image);
            $missing = array_filter($missing, fn ($size) => $size < $width);
            if (!$missing) {
                return;
            }
            $dirname = pathinfo($targetPath, PATHINFO_DIRNAME) . '/sizes';
            if (!file_exists($dirname)) {
                mkdir($dirname, 0755, true);
            }
            $height = imagesy($image);
            foreach ($missing as $size) {
                $copy = $this->resize($image, $size, max(1, (int) round($height * $size / $width)), false);
                imageinterlace($copy, true);
                imagejpeg($copy, self::getResizedPath($targetPath, $size), $this->copyQuality);
            }
        } catch (\Throwable $e) {
            // Pages fall back to the original image
        }
    }

    /**
     * Saves the JPEG XL copies of an image and of its smaller copies. Existing copies are kept
     */
    public function generateJxl(string $targetPath) : void
    {
        $this->saveJxl($targetPath);
        foreach ($this->widths as $width) {
            $this->saveJxl(self::getResizedPath($targetPath, $width));
        }
    }

    /**
     * Saves the JPEG XL copy of an image (see getJxlPath) if it has none: a JPEG repacked without loss, the same
     * picture bit for bit and about 20% smaller, or a lossless PNG. Kept only when smaller than the image, or the
     * browser would download more for the same picture. The server's PHP can't write JPEG XL, so this runs cjxl
     */
    public function saveJxl(string $path) : void
    {
        $options = ['jpg' => '--lossless_jpeg=1', 'jpeg' => '--lossless_jpeg=1', 'png' => '-d 0'];
        $option = $options[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        $jxl = self::getJxlPath($path);
        $cjxl = self::getCjxl();
        if (!$option || !$cjxl || !is_file($path) || file_exists($jxl) || file_exists(self::getNoJxlPath($path))) {
            return;
        }
        // One at a time per image: the admin page asks for the photos it just uploaded while their copies are made.
        // The lock goes when the process does, even if it's stopped halfway
        $lock = @fopen("$jxl.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            if (file_exists($jxl)) {
                return;
            }
            // Written under another name first: www/.htaccess sends the copy as soon as it exists
            $tmp = "$jxl.tmp";
            // Without worker threads: the server refuses them (cjxl stops with "Resource temporarily unavailable")
            exec(
                escapeshellarg($cjxl) . ' ' . escapeshellarg($path) . ' ' . escapeshellarg($tmp) . " $option --num_threads=0 --quiet 2>&1",
                $output,
                $status
            );
            if ($status === 0 && is_file($tmp) && filesize($tmp) < filesize($path)) {
                rename($tmp, $jxl);
            } elseif (file_exists($tmp)) {
                unlink($tmp);
                // Made but not smaller: it would be the same the next time. A failure (no cjxl) is tried again
                if ($status === 0) {
                    touch(self::getNoJxlPath($path));
                }
            }
        } finally {
            @unlink("$jxl.lock");
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * libjxl's cjxl: on the server the one deploy.yml uploads to bin/cjxl, elsewhere the one installed, if any
     */
    private static function getCjxl() : ?string
    {
        static $cjxl = false;
        if ($cjxl === false) {
            $cjxl = dirname(__DIR__, 2) . '/bin/cjxl';
            if (!is_executable($cjxl)) {
                $cjxl = function_exists('exec') ? trim((string) @exec('command -v cjxl 2>/dev/null')) ?: null : null;
            }
        }
        return $cjxl;
    }

    /**
     * Applies the EXIF orientation of a photo: GD ignores it, browsers don't
     */
    private function readUpright(string $path): \GdImage
    {
        $image = @imagecreatefromstring(file_get_contents($path));
        if (!$image) {
            throw new \RuntimeException("Could not decode $path");
        }
        imagepalettetotruecolor($image);
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = $exif['Orientation'] ?? 1;
        if (in_array($orientation, [2, 4, 5, 7])) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 4 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;
        return $angle ? imagerotate($image, $angle, 0) : $image;
    }

    private function getPathWithSuffix(string $path, string $suffix) : string
    {
        $info = pathinfo($path);
        return $info['dirname'] . '/' . $info['filename'] . '_' . $suffix . '.' . $info['extension'];
    }

    private function resize(\GdImage $image, int $width, int $height, bool $transparent): \GdImage
    {
        $copy = imagecreatetruecolor($width, $height);
        if ($transparent) {
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
        } else {
            // JPEG has no transparency: see-through parts of a PNG turn white.
            imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        }
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        return $copy;
    }

    private function prepareOriginal(string $path): void
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'])) {
            return;
        }
        [$width, $height] = getimagesize($path) ?: [0, 0];
        $shrink = $this->maxSize && max($width, $height) > $this->maxSize;
        if (!$shrink) {
            if (!$this->stripExif) {
                return;
            }
            $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            // Upright JPEGs: drop EXIF/XMP/COM segments without re-encoding the image pixels.
            if (in_array($extension, ['jpg', 'jpeg']) && $orientation <= 1 && $this->stripJpegMetadata($path)) {
                return;
            }
            if (!$exif || !array_intersect(['Orientation', 'GPSLatitude', 'Make', 'DateTimeOriginal'], array_keys($exif))) {
                return;
            }
        }
        // GD holds the whole picture in memory: running out would be a fatal error, not an exception.
        if ($width * $height * 6 > 400 * 1024 * 1024) {
            return;
        }
        ini_set('memory_limit', '512M');
        $tmp = "$path.tmp";
        try {
            $image = $this->readUpright($path);
            if ($shrink) {
                $ratio = $this->maxSize / max($width, $height);
                $image = $this->resize(
                    $image,
                    max(1, (int) round(imagesx($image) * $ratio)),
                    max(1, (int) round(imagesy($image) * $ratio)),
                    $extension === 'png' || $extension === 'webp'
                );
            }
            $quality = $shrink ? 80 : 95;
            $saved = match ($extension) {
                'png' => imagepng($image, $tmp),
                'webp' => imagewebp($image, $tmp, $quality),
                default => imagejpeg($image, $tmp, $quality),
            };
            if ($saved && filesize($tmp) > 0) {
                rename($tmp, $path);
            }
        } catch (\Throwable $e) {
            // Keep the original file if it can't be processed.
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    /**
     * Strips EXIF, XMP and comment segments from a JPEG without re-encoding its pixels (keeps ICC profiles intact).
     * Returns false if the file isn't a well-formed JPEG, so the caller can fall back to GD.
     */
    private function stripJpegMetadata(string $path): bool
    {
        $data = @file_get_contents($path);
        if ($data === false || strlen($data) < 4 || substr($data, 0, 2) !== "\xFF\xD8") {
            return false;
        }
        $len = strlen($data);
        $pos = 2;
        $out = "\xFF\xD8";
        $stripped = false;
        $foundSos = false;
        while ($pos < $len) {
            if (ord($data[$pos]) !== 0xFF) {
                return false;
            }
            $markerStart = $pos;
            while ($pos < $len && ord($data[$pos]) === 0xFF) {
                $pos++;
            }
            if ($pos >= $len) {
                return false;
            }
            $marker = ord($data[$pos]);
            $pos++;
            if ($marker === 0xDA) {
                // Start of Scan: copy the rest of the file verbatim (compressed image data + EOI).
                $out .= substr($data, $markerStart);
                $foundSos = true;
                break;
            }
            if ($marker === 0xD9) {
                $out .= "\xFF\xD9";
                break;
            }
            if ($marker === 0x00 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                $out .= "\xFF" . chr($marker);
                continue;
            }
            if ($pos + 2 > $len) {
                return false;
            }
            $segmentLength = (ord($data[$pos]) << 8) | ord($data[$pos + 1]);
            if ($segmentLength < 2 || $pos + $segmentLength > $len) {
                return false;
            }
            $payload = substr($data, $pos + 2, $segmentLength - 2);
            $drop = $marker === 0xFE
                || ($marker === 0xE1 && (
                    str_starts_with($payload, "Exif\0\0")
                    || str_starts_with($payload, "http://ns.adobe.com/xap/1.0/\0")
                    || str_starts_with($payload, "http://ns.adobe.com/xmp/extension/\0")
                ));
            if ($drop) {
                $stripped = true;
            } else {
                $out .= "\xFF" . chr($marker) . substr($data, $pos, $segmentLength);
            }
            $pos += $segmentLength;
        }
        if (!$foundSos) {
            return false;
        }
        if (!$stripped) {
            return true;
        }
        $tmp = "$path.tmp";
        try {
            if (@file_put_contents($tmp, $out) === strlen($out)) {
                return @rename($tmp, $path);
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
        return false;
    }
}
