<?php

namespace App\Photos\Table;

use App\Photos\Entity\Album;
use Framework\Database\NoRecordException;
use Framework\Database\Query;
use Framework\Database\Table;

class AlbumTable extends Table
{
    protected $table = 'photo_albums';

    protected $entity = Album::class;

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
     * Photographers already used, newest first, each with their most recent Instagram URL (or null)
     * @return array<string, ?string>
     */
    public function findPhotographers() : array
    {
        $rows = $this->getPdo()
            ->query('SELECT photographer FROM photo_albums WHERE photographer IS NOT NULL ORDER BY id DESC')
            ->fetchAll(\PDO::FETCH_COLUMN);
        $photographers = [];
        foreach ($rows as $raw) {
            [$name, $handle] = Album::parsePhotographer((string) $raw);
            if ($name === null) {
                continue;
            }
            if (!array_key_exists($name, $photographers)) {
                $photographers[$name] = $handle !== null ? Album::instagramUrl($handle) : null;
            } elseif ($photographers[$name] === null && $handle !== null) {
                $photographers[$name] = Album::instagramUrl($handle);
            }
        }
        return $photographers;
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
