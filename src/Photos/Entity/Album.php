<?php

namespace App\Photos\Entity;

class Album
{
    public $id;

    public $title;

    public $slug;

    public $collection;

    public $photographer;

    /**
     * Instagram profile URL of the first photographer, decoded from the photographer column ("Name|handle")
     */
    public $photographerInstagram;

    /**
     * Instagram username without @ of the first photographer
     */
    public $photographerInstagramHandle;

    /**
     * All photographers of the album, each with name, handle and instagram URL
     * @var array<int, array{name: ?string, handle: ?string, instagram: ?string}>
     */
    public $photographers = [];

    public $eventId;

    /**
     * The password that opens it (PhotoAccess). Empty: everyone sees it
     */
    public $password;

    /**
     * The photo chosen as cover, if any: coverId is the one to show (AlbumTable::findAllWithCovers)
     */
    public $coverPhotoId;

    public $createdAt;

    /**
     * Number of photos, the cover's id and the soirée's date, when the query asks for them
     * (AlbumTable::findAllWithCovers)
     */
    public $photoCount = 0;

    public $coverId;

    public $eventDate;

    public function setPhotographer(?string $value) : void
    {
        [$name, $handle] = self::parsePhotographer($value);
        $this->setPhotographers($name !== null || $handle !== null ? [self::makePhotographer($name, $handle)] : []);
    }

    /**
     * @param array<int, array{name: ?string, handle: ?string, instagram?: ?string}> $photographers
     */
    public function setPhotographers(array $photographers) : void
    {
        $list = [];
        foreach ($photographers as $item) {
            $entry = self::makePhotographer($item['name'] ?? null, $item['handle'] ?? null);
            if ($entry['name'] !== null || $entry['handle'] !== null) {
                $list[] = $entry;
            }
        }
        $this->photographers = $list;
        $first = $list[0] ?? null;
        $this->photographer = $first ? $first['name'] : null;
        $this->photographerInstagramHandle = $first ? $first['handle'] : null;
        $this->photographerInstagram = $first ? $first['instagram'] : null;
    }

    /**
     * @return array{name: ?string, handle: ?string, instagram: ?string}
     */
    public static function makePhotographer(?string $name, ?string $handle) : array
    {
        $name = $name !== null ? trim($name) : '';
        $name = $name !== '' ? $name : null;
        $handle = $handle !== null && self::isValidInstagramHandle($handle) ? $handle : null;
        return [
            'name' => $name,
            'handle' => $handle,
            'instagram' => $handle !== null ? self::instagramUrl($handle) : null,
        ];
    }

    /**
     * Splits the stored photographer value ("Name|handle", or just "Name") into display name and Instagram handle
     * @return array{0: ?string, 1: ?string}
     */
    public static function parsePhotographer(?string $value) : array
    {
        if ($value === null || $value === '') {
            return [null, null];
        }
        $pos = strrpos($value, '|');
        if ($pos !== false) {
            $handle = substr($value, $pos + 1);
            if (self::isValidInstagramHandle($handle)) {
                $name = trim(substr($value, 0, $pos));
                return [$name !== '' ? $name : null, $handle];
            }
        }
        return [$value, null];
    }

    /**
     * Packs display name and optional Instagram handle into the existing photo_albums.photographer column
     */
    public static function formatPhotographer(?string $name, ?string $handle) : ?string
    {
        $name = $name !== null ? trim($name) : '';
        if ($handle !== null && $handle !== '') {
            return $name . '|' . $handle;
        }
        return $name !== '' ? $name : null;
    }

    /**
     * Value for photo_albums.photographer (varchar 100): keeps "Name|handle" when one photographer fits,
     * otherwise a readable comma-separated list of names (full list with handles lives in values)
     * @param array<int, array{name: ?string, handle: ?string}> $photographers
     */
    public static function summarizePhotographers(array $photographers) : ?string
    {
        if (empty($photographers)) {
            return null;
        }
        if (count($photographers) === 1) {
            $packed = self::formatPhotographer($photographers[0]['name'], $photographers[0]['handle']);
            if ($packed !== null && mb_strlen($packed) <= 100) {
                return $packed;
            }
        }
        $labels = [];
        foreach ($photographers as $item) {
            if ($item['name'] !== null) {
                $labels[] = $item['name'];
            } elseif ($item['handle'] !== null) {
                $labels[] = '@' . $item['handle'];
            }
        }
        if (empty($labels)) {
            return null;
        }
        return mb_strimwidth(implode(', ', $labels), 0, 100, '…');
    }

    public static function instagramUrl(string $handle) : string
    {
        return 'https://www.instagram.com/' . $handle . '/';
    }

    public static function isValidInstagramHandle(string $handle) : bool
    {
        return (bool) preg_match('/^(?!\.)(?!.*\.\.)[A-Za-z0-9._]{1,30}(?<!\.)$/', $handle);
    }

    /**
     * Anchor of the album's collection on /photos, for the breadcrumb
     */
    public function getCollectionSlug() : string
    {
        return self::slugify((string) $this->collection);
    }

    /**
     * "Semaine 5 26-27" => "semaine-5-26-27"
     */
    public static function slugify(string $text) : string
    {
        $text = strtr(mb_strtolower(trim($text)), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae'
        ]);
        return trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-') ?: 'album';
    }
}
