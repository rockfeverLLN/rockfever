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
     * Instagram profile URL, decoded from the photographer column ("Name|handle") so no extra SQL column is needed
     */
    public $photographerInstagram;

    /**
     * Instagram username without @, decoded from the photographer column
     */
    public $photographerInstagramHandle;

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
        [$this->photographer, $this->photographerInstagramHandle] = self::parsePhotographer($value);
        $this->photographerInstagram = $this->photographerInstagramHandle !== null
            ? self::instagramUrl($this->photographerInstagramHandle)
            : null;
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
