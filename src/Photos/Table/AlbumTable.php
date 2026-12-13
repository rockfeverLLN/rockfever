<?php

namespace App\Photos\Table;

use App\Photos\Entity\Album;
use Framework\Database\NoRecordException;
use Framework\Database\Query;
use Framework\Database\Table;

class AlbumTable extends Table
{
    /**
     * Stored in the existing `values` table when an album has multiple photographers (or a name+handle > 100 chars),
     * so no SQL migration is needed
     */
    const PHOTOGRAPHERS_VALUE = 'PHOTO_ALBUM_PHOTOGRAPHERS';

    protected $table = 'photo_albums';

    protected $entity = Album::class;

    /**
     * @var array<int, array<int, array{name: ?string, handle: ?string}>>|null
     */
    private ?array $storedPhotographers = null;

    /**
     * Albums with their soirée, for its date
     */
    public function makeAccessQuery() : Query
    {
        return $this->makeQuery()
            ->select('p.*')
            ->join('events AS e', 'e.id = p.event_id');
    }

    /**
     * @throws NoRecordException
     */
    public function findForAccess(int $id) : Album
    {
        return $this->makeAccessQuery()->where('p.id = :id')->params(['id' => $id])->fetchOrFail();
    }

    /**
     * @throws NoRecordException
     */
    public function findBySlugForAccess(string $slug) : Album
    {
        return $this->makeAccessQuery()->where('p.slug = :slug')->params(['slug' => $slug])->fetchOrFail();
    }

    /**
     * By the date of their soirée, newest first (those without one, by when they were made), with their number of
     * photos and their cover: the photo chosen for it if it's still in the album, else the first one
     */
    public function findAllWithCovers() : Query
    {
        return $this->makeAccessQuery()
            ->select(
                'p.*',
                'e.date AS event_date',
                '(SELECT COUNT(*) FROM photos WHERE album_id = p.id) AS photo_count',
                'COALESCE(
                    (SELECT id FROM photos WHERE id = p.cover_photo_id AND album_id = p.id),
                    (SELECT id FROM photos WHERE album_id = p.id ORDER BY id LIMIT 1)
                ) AS cover_id'
            )
            ->order('COALESCE(e.date, DATE(p.created_at)) DESC, p.id DESC');
    }

    /**
     * The soirées an album can belong to, newest first, with their photo password: a new album takes it
     * @return object[] id, title, date, photos_password
     */
    public function findEvents() : array
    {
        return $this->getPdo()
            ->query('SELECT id, title, date, photos_password FROM events ORDER BY date DESC, id DESC')
            ->fetchAll(\PDO::FETCH_OBJ);
    }

    public function eventExists(int $id) : bool
    {
        $query = $this->getPdo()->prepare('SELECT id FROM events WHERE id = ?');
        $query->execute([$id]);
        return $query->fetchColumn() !== false;
    }

    /**
     * Collections already used, to suggest them when making an album
     */
    public function findCollections() : array
    {
        return $this->getPdo()
            ->query('SELECT collection FROM photo_albums GROUP BY collection ORDER BY MAX(id) DESC')
            ->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Hydrates the full photographers list on each album from `values` when stored there
     * @param iterable<Album> $albums
     * @return Album[]
     */
    public function attachPhotographers(iterable $albums) : array
    {
        $list = is_array($albums) ? $albums : iterator_to_array($albums);
        if (empty($list)) {
            return $list;
        }
        $stored = $this->readStoredPhotographers();
        foreach ($list as $album) {
            $id = (int) $album->id;
            if (isset($stored[$id])) {
                $album->setPhotographers($stored[$id]);
            }
        }
        return $list;
    }

    /**
     * Stores an album's photographers in `values` when needed (2+ photographers, or 1 exceeding varchar(100)),
     * and clears any previous entry when the photo_albums.photographer column holds it on its own
     * @param array<int, array{name: ?string, handle: ?string}> $photographers
     */
    public function savePhotographers(int $albumId, array $photographers) : void
    {
        $needsExtra = count($photographers) > 1;
        if (count($photographers) === 1) {
            $packed = Album::formatPhotographer($photographers[0]['name'], $photographers[0]['handle']);
            $needsExtra = $packed !== null && mb_strlen($packed) > 100;
        }
        $stored = $this->readStoredPhotographers();
        if ($needsExtra) {
            $stored[$albumId] = array_values(array_map(
                fn (array $item) => ['name' => $item['name'], 'handle' => $item['handle']],
                $photographers
            ));
            $this->writeStoredPhotographers($stored);
        } elseif (isset($stored[$albumId])) {
            unset($stored[$albumId]);
            $this->writeStoredPhotographers($stored);
        }
    }

    public function deletePhotographers(int $albumId) : void
    {
        $stored = $this->readStoredPhotographers();
        if (isset($stored[$albumId])) {
            unset($stored[$albumId]);
            $this->writeStoredPhotographers($stored);
        }
    }

    /**
     * Photographers already used, newest first, each with their most recent Instagram URL (or null)
     * @return array<string, ?string>
     */
    public function findPhotographers() : array
    {
        $rows = $this->getPdo()
            ->query('SELECT id, photographer FROM photo_albums ORDER BY id DESC')
            ->fetchAll(\PDO::FETCH_NUM);
        $stored = $this->readStoredPhotographers();
        $photographers = [];
        foreach ($rows as [$id, $raw]) {
            $albumId = (int) $id;
            if (isset($stored[$albumId])) {
                $entries = $stored[$albumId];
            } elseif ($raw !== null) {
                [$name, $handle] = Album::parsePhotographer((string) $raw);
                $entries = [['name' => $name, 'handle' => $handle]];
            } else {
                continue;
            }
            foreach ($entries as $entry) {
                $name = $entry['name'] ?? null;
                $handle = $entry['handle'] ?? null;
                if ($name === null || $name === '') {
                    continue;
                }
                $url = $handle !== null && Album::isValidInstagramHandle($handle) ? Album::instagramUrl($handle) : null;
                if (!array_key_exists($name, $photographers)) {
                    $photographers[$name] = $url;
                } elseif ($photographers[$name] === null && $url !== null) {
                    $photographers[$name] = $url;
                }
            }
        }
        return $photographers;
    }

    /**
     * @return array<int, array<int, array{name: ?string, handle: ?string}>>
     */
    private function readStoredPhotographers() : array
    {
        if ($this->storedPhotographers !== null) {
            return $this->storedPhotographers;
        }
        try {
            $query = $this->getPdo()->prepare('SELECT value FROM `values` WHERE name = ?');
            $query->execute([self::PHOTOGRAPHERS_VALUE]);
            $raw = $query->fetchColumn();
        } catch (\PDOException) {
            return $this->storedPhotographers = [];
        }
        if (!is_string($raw) || $raw === '') {
            return $this->storedPhotographers = [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $this->storedPhotographers = [];
        }
        $result = [];
        foreach ($decoded as $albumId => $items) {
            if (!is_array($items)) {
                continue;
            }
            $entries = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = isset($item['name']) && is_string($item['name']) && trim($item['name']) !== '' ? trim($item['name']) : null;
                $handle = isset($item['handle']) && is_string($item['handle']) && Album::isValidInstagramHandle($item['handle'])
                    ? $item['handle']
                    : null;
                if ($name !== null || $handle !== null) {
                    $entries[] = ['name' => $name, 'handle' => $handle];
                }
            }
            if (!empty($entries)) {
                $result[(int) $albumId] = $entries;
            }
        }
        return $this->storedPhotographers = $result;
    }

    /**
     * @param array<int, array<int, array{name: ?string, handle: ?string}>> $map
     */
    private function writeStoredPhotographers(array $map) : void
    {
        $json = empty($map) ? '{}' : (json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
        $pdo = $this->getPdo();
        $find = $pdo->prepare('SELECT id FROM `values` WHERE name = ?');
        $find->execute([self::PHOTOGRAPHERS_VALUE]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $insert = $pdo->prepare('INSERT INTO `values` (name, value, label, type) VALUES (?, ?, ?, ?)');
            $insert->execute([self::PHOTOGRAPHERS_VALUE, $json, 'Photographes des albums', 'json']);
        } else {
            $update = $pdo->prepare('UPDATE `values` SET value = ? WHERE id = ?');
            $update->execute([$json, (int) $id]);
        }
        $this->storedPhotographers = $map;
    }

    /**
     * A slug no other album has: "semaine-5", then "semaine-5-2"...
     */
    public function makeSlug(string $title, ?int $exclude = null) : string
    {
        $base = Album::slugify($title);
        $slug = $base;
        for ($i = 2; $this->entryExists('slug', $slug, $exclude); $i++) {
            $slug = "$base-$i";
        }
        return $slug;
    }
}
