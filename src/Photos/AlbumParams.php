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

    const MAX_PHOTOGRAPHERS = 20;

    /**
     * @return array|null The fields (including 'photographers' list for AlbumTable::savePhotographers), or null if invalid
     */
    public static function fromRequest(ServerRequestInterface $request) : ?array
    {
        $body = $request->getParsedBody() ?? [];
        $params = [];
        foreach (['title', 'collection', 'password'] as $key) {
            $params[$key] = is_string($body[$key] ?? null) ? trim($body[$key]) : '';
        }
        $validator = (new Validator($params))
            ->notEmpty('title', 'collection')
            ->length('title', null, 100)
            ->length('collection', null, 100);
        if ($params['password'] !== '') {
            $validator->length('password', 4, 100);
        }
        if (!$validator->isValid()) {
            return null;
        }
        $photographers = self::parsePhotographers($body);
        if ($photographers === null) {
            return null;
        }
        $params['photographer'] = Album::summarizePhotographers($photographers);
        $params['photographers'] = $photographers;
        $params['password'] = $params['password'] ?: null;
        $event = $body['event_id'] ?? '';
        $params['event_id'] = is_string($event) && ctype_digit($event) ? (int) $event : null;
        return $params;
    }

    /**
     * Reads photographers[] + photographer_instagrams[] (or legacy single photographer + photographer_instagram)
     * @return array<int, array{name: ?string, handle: ?string}>|null
     */
    private static function parsePhotographers(array $body) : ?array
    {
        if (isset($body['photographers']) && is_array($body['photographers'])) {
            $names = array_values($body['photographers']);
            $instagrams = isset($body['photographer_instagrams']) && is_array($body['photographer_instagrams'])
                ? array_values($body['photographer_instagrams'])
                : [];
        } else {
            $names = [is_string($body['photographer'] ?? null) ? $body['photographer'] : ''];
            $instagrams = [is_string($body['photographer_instagram'] ?? null) ? $body['photographer_instagram'] : ''];
        }
        $count = max(count($names), count($instagrams));
        $photographers = [];
        for ($i = 0; $i < $count; $i++) {
            $name = is_string($names[$i] ?? null) ? trim($names[$i]) : '';
            $rawInstagram = is_string($instagrams[$i] ?? null) ? trim($instagrams[$i]) : '';
            if ($name === '' && $rawInstagram === '') {
                continue;
            }
            if (mb_strlen($name) > 100) {
                return null;
            }
            $handle = self::parseInstagram($rawInstagram);
            if ($handle === false) {
                return null;
            }
            $photographers[] = [
                'name' => $name !== '' ? $name : null,
                'handle' => $handle,
            ];
            if (count($photographers) > self::MAX_PHOTOGRAPHERS) {
                return null;
            }
        }
        return $photographers;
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
