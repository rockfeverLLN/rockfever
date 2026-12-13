<?php

namespace App\Photos;

use App\Photos\Entity\Album;
use Framework\Validator;
use Psr\Http\Message\ServerRequestInterface;

/**
 * An album's fields from the admin's forms (new album, and edit). The soirée (event_id) is checked by the action.
 * The password is optional: without one, the album is public
 */
class AlbumParams
{
    const ERROR = 'Donne un titre et une collection à l\'album (100 caractères au plus), un compte Instagram valide ou aucun, et un mot de passe de 4 à 100 caractères ou aucun';

    /**
     * @return array|null The fields, or null if the title or the collection is missing, the Instagram invalid, or the password too short
     */
    public static function fromRequest(ServerRequestInterface $request) : ?array
    {
        $body = $request->getParsedBody() ?? [];
        $params = [];
        foreach (['title', 'collection', 'photographer', 'photographer_instagram', 'password'] as $key) {
            $params[$key] = is_string($body[$key] ?? null) ? trim($body[$key]) : '';
        }
        $validator = (new Validator($params))
            ->notEmpty('title', 'collection')
            ->length('title', null, 100)
            ->length('collection', null, 100)
            ->length('photographer', null, 100);
        if ($params['password'] !== '') {
            $validator->length('password', 4, 100);
        }
        if (!$validator->isValid()) {
            return null;
        }
        $instagram = self::parseInstagram($params['photographer_instagram']);
        unset($params['photographer_instagram']);
        if ($instagram === false) {
            return null;
        }
        $storedPhotographer = Album::formatPhotographer($params['photographer'], $instagram);
        if ($storedPhotographer !== null && mb_strlen($storedPhotographer) > 100) {
            return null;
        }
        $params['photographer'] = $storedPhotographer;
        $params['password'] = $params['password'] ?: null;
        $event = $body['event_id'] ?? '';
        $params['event_id'] = is_string($event) && ctype_digit($event) ? (int) $event : null;
        return $params;
    }

    /**
     * Accepts an Instagram profile URL or handle (@user or user); returns the handle, null when empty, or false if invalid
     * @return string|false|null
     */
    public static function parseInstagram(string $value)
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('#^(?:https?://)?(?:www\.|m\.)?instagram\.com/([^/?\#]+)(?:/(?:[?\#].*)?|[?\#].*)?$#i', $value, $matches)) {
            $handle = $matches[1];
        } elseif (str_starts_with($value, '@')) {
            $handle = substr($value, 1);
        } elseif (preg_match('#^(?:https?://)?(?:www\.|m\.)?instagram\.com/?$#i', $value)) {
            return false;
        } else {
            $handle = $value;
        }
        if (!Album::isValidInstagramHandle($handle)) {
            return false;
        }
        return $handle;
    }
}
