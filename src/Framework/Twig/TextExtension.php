<?php
/**.
 * User: Nicolas van de Walle
 * Date: 12-Feb-18
 * Time: 17:04
 */

namespace Framework\Twig;

use Framework\Background;
use Framework\Upload;

class TextExtension extends \Twig\Extension\AbstractExtension
{

    /**
     * Makes the smaller copies of the images that have none (config/config.php). Without it, they're shown as they are
     * @var Upload|null
     */
    private $upload;

    /**
     * Slugs already assigned during this request (slug => real source path), so two different images never collide
     * @var array<string, string>
     */
    private array $usedSlugs = [];

    public function __construct(?Upload $upload = null)
    {
        $this->upload = $upload;
    }

    /**
     * @return \Twig\TwigFilter[]
     */
    public function getFilters() : array
    {
        return [
            new \Twig\TwigFilter('excerpt', [$this, 'excerpt']),
            new \Twig\TwigFilter('toSearch', [$this, 'toSearch']),
            new \Twig\TwigFilter('statusToText', [$this, 'statusToText'], [
                'is_safe' => ['html']
            ]),
            new \Twig\TwigFilter('round', [$this, 'round']),
            new \Twig\TwigFilter('lazyImages', [$this, 'lazyImages']),
            new \Twig\TwigFilter('withoutEmptyParagraphs', [$this, 'withoutEmptyParagraphs']),
            new \Twig\TwigFilter('defaultAlt', [$this, 'defaultAlt']),
            new \Twig\TwigFilter('typography', [$this, 'typography'], ['is_safe' => ['html']])
        ];
    }

    /**
     * French typography for the text written in the admin, so every page follows the same rules: a no-break
     * space before : and inside « », a narrow one before ; ! ? (added when missing before ! and ?), and
     * apostrophes as ’. Also drops the "�" left by characters a database couldn't store.
     * Only the text changes, never the tags, comments, scripts or styles. Takes HTML: escape plain text first
     * (description|e|typography)
     * @param string|null $content
     * @return string
     */
    public function typography(?string $content) : string
    {
        $parts = preg_split(
            '#(<!--.*?-->|<script\b.*?</script>|<style\b.*?</style>|<[^>]*>)#is',
            $content ?? '',
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        foreach ($parts as $i => $part) {
            // Odd parts are the tags
            if ($i % 2 === 1 || trim($part) === '') {
                continue;
            }
            $text = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = str_replace("\u{FFFD}", '', $text);
            $text = preg_replace("/(?<=\p{L})'(?=\p{L})/u", '’', $text);
            // "personnes!" gets its space, "page.php?id=1" doesn't
            $text = preg_replace('/(?<=[\p{L}\d)])(?=[!?]+(?:\s|$|[)»"]))/u', "\u{202F}", $text);
            $text = preg_replace('/[ \x{A0}\x{202F}]+(?=[!?;])/u', "\u{202F}", $text);
            $text = preg_replace('/[ \x{A0}\x{202F}]+(?=:)/u', "\u{A0}", $text);
            $text = preg_replace(['/«[ \x{A0}\x{202F}]*/u', '/[ \x{A0}\x{202F}]*»/u'], ["«\u{A0}", "\u{A0}»"], $text);
            $parts[$i] = htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
        }
        return implode('', $parts);
    }

    /**
     * Removes the blank paragraphs (<p>&nbsp;</p>) the admin editor leaves when pressing Enter several times, and
     * the empty bold, emphasis and underline tags (not <i> or <span>, which can be icons) it leaves when bold is turned on with nothing typed (<strong> </strong>):
     * SEO audits report those as errors. The inline tags go first, so a paragraph that only held one goes too
     * @param string|null $content
     * @return string
     */
    public function withoutEmptyParagraphs(?string $content) : string
    {
        $blank = '(?:\s|&nbsp;|\x{a0})*';
        $content = $content ?? '';
        // Repeated for nested ones (<strong><em> </em></strong>)
        do {
            $content = preg_replace('#<(b|strong|em|u)\b[^>]*>' . $blank . '</\1>#iu', ' ', $content, -1, $count);
        } while ($count > 0);
        return preg_replace('#<p\b[^>]*>(?:\s|&nbsp;|\x{a0}|<br\s*/?>)*</p>\s*#iu', '', $content);
    }

    /**
     * Gives the images written in the admin without a description (alt="" or no alt) the one passed, as the staff
     * cards' photos get the member's name: a blank alt tells screen readers and search engines the image says nothing
     * @param string|null $content
     * @param string|null $alt
     * @return string
     */
    public function defaultAlt(?string $content, ?string $alt) : string
    {
        $alt = trim((string) $alt);
        if ($alt === '') {
            return $content ?? '';
        }
        $alt = htmlspecialchars($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_replace_callback('/<img\b[^>]*>/i', function ($match) use ($alt) {
            $tag = $match[0];
            if (preg_match('/\salt=(["\'])\s*\1/i', $tag)) {
                return preg_replace('/\salt=(["\'])\s*\1/i', ' alt="' . $alt . '"', $tag, 1);
            }
            if (!preg_match('/\salt=/i', $tag)) {
                return substr_replace($tag, '<img alt="' . $alt . '"', 0, 4);
            }
            return $tag;
        }, $content ?? '');
    }

    /**
     * @param string $content
     * @param int $maxLength
     * @return string
     */
    public function excerpt(?string $content, int $maxLength = 100) : string
    {
        if (is_null($content)) {
            return '';
        }
        $content = trim(preg_replace("/<[^>]*>/", '', $content));
        if (mb_strlen($content) > $maxLength) {
            $excerpt = mb_substr($content, 0, $maxLength);
            $lastSpace = mb_strrpos($excerpt, ' ');
            return mb_substr($excerpt, 0, $lastSpace) . '...';
        }
        return $content;
    }

    /**
     * For a search URL: "AC/DC & co" becomes "AC%2FDC+%26+co", where a "&" or "#" would have cut the query
     */
    public function toSearch(?string $title) : string
    {
        return urlencode(trim(preg_replace('/\s+/', ' ', (string) $title)));
    }

    public function round(float $value, int $precision = 2)
    {

        return round($value, $precision);
    }

    /**
     * Adds loading="lazy" to the <img> tags of an HTML string, except the first $eager ones,
     * publishes clean slug-named static copies for about images, adds responsive srcset/sizes,
     * and wraps images with JPEG XL copies in <picture><source type="image/jxl">
     * @param string|null $content
     * @param int $eager
     * @param string|null $sizes The width the images are shown at, as a sizes attribute, when not the home column's
     * @param string|null $label Human-readable label (e.g. section or staff member title) used to name published images
     * @return string
     */
    public function lazyImages(?string $content, int $eager = 0, ?string $sizes = null, ?string $label = null) : string
    {
        if (is_null($content)) {
            return '';
        }
        $count = 0;
        return preg_replace_callback('/(<picture\b[^>]*>.*?<\/picture>)|(<img\b[^>]*>)/is', function ($match) use (&$count, $eager, $sizes, $label) {
            if ($match[1] !== '') {
                return $match[0];
            }
            $tag = $this->cleanSrc($this->pastedToFile($match[2]));
            [$tag, $jxlSrcset, $jxlSizes] = $this->optimizeImage($tag, $sizes, $label);
            if (!preg_match('/\bloading=/i', $tag) && $count++ >= $eager) {
                $tag = substr_replace($this->addAspectRatio($tag), '<img loading="lazy" decoding="async"', 0, 4);
            }
            if ($jxlSrcset !== null) {
                $sizesAttr = $jxlSizes !== null ? sprintf(' sizes="%s"', $jxlSizes) : '';
                return sprintf('<picture><source srcset="%s"%s type="image/jxl">%s</picture>', $jxlSrcset, $sizesAttr, $tag);
            }
            return $tag;
        }, $content);
    }

    /**
     * Writes the width and height attributes as a CSS aspect-ratio. The stylesheet's height: auto overrides the
     * height attribute, and Chrome then reports the lazy image as unsized: it would take no room until loaded
     */
    private function addAspectRatio(string $tag) : string
    {
        if (!preg_match('/\swidth=["\']?(\d+)/i', $tag, $width)
            || !preg_match('/\sheight=["\']?(\d+)/i', $tag, $height)
            || (int) $width[1] === 0 || (int) $height[1] === 0
        ) {
            return $tag;
        }
        $ratio = sprintf('aspect-ratio: %d / %d;', $width[1], $height[1]);
        if (preg_match('/\sstyle=(["\'])(.*?)\1/is', $tag, $style, PREG_OFFSET_CAPTURE)) {
            if (stripos($style[2][0], 'aspect-ratio') !== false) {
                return $tag;
            }
            $value = rtrim(trim($style[2][0]), ';');
            return substr_replace($tag, ($value === '' ? '' : $value . '; ') . $ratio, $style[2][1], strlen($style[2][0]));
        }
        return substr_replace($tag, sprintf('<img style="%s"', $ratio), 0, 4);
    }

    /**
     * Points an image pasted into the editor, which keeps it in the text as a base64 data: URL, to a copy of it in
     * www/images/about/pasted/ (named after its content, saved the first time). Otherwise every visit downloads it
     * inside the page, a third bigger, before anything else, and no browser cache keeps it
     */
    private function pastedToFile(string $tag) : string
    {
        return preg_replace_callback(
            '/(\ssrc=)(["\'])data:image\/[a-z]+;base64,([A-Za-z0-9+\/=\s]+)\2/i',
            function ($match) {
                $data = base64_decode($match[3], true);
                $type = $data === false ? false : getimagesizefromstring($data);
                // Pictures only, saved under the extension of what they really are
                $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
                if (!$type || !isset($extensions[$type[2]])) {
                    return $match[0];
                }
                $path = 'about/pasted/' . substr(hash('sha256', $data), 0, 20) . '.' . $extensions[$type[2]];
                $file = dirname(__DIR__, 3) . '/www/images/' . $path;
                if (!is_file($file)) {
                    // Written aside then renamed, so a visitor never gets half a file. If it can't be saved, the
                    // image stays in the page
                    $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.part';
                    if ((!is_dir(dirname($file)) && !@mkdir(dirname($file), 0755, true))
                        || @file_put_contents($temporary, $data) !== strlen($data)
                        || !@rename($temporary, $file)
                    ) {
                        @unlink($temporary);
                        return $match[0];
                    }
                }
                return $match[1] . $match[2] . self::imageUrl($path) . $match[2];
            },
            $tag,
            1
        );
    }

    /**
     * Writes the src of this site's images as /images/... with its spaces encoded. The editor inserts
     * ../../images/photo staff.jpg: invalid HTML, and link checkers resolve it to a page that doesn't exist
     */
    private function cleanSrc(string $tag) : string
    {
        return preg_replace_callback(
            '/(\ssrc=)(["\'])(?:https?:\/\/(?:www\.)?rockfever\.be)?[.\/]*images\/([^"\'?#]+)\2/i',
            function ($match) {
                $path = rawurldecode(html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5));
                return str_contains($path, '..') ? $match[0] : $match[1] . $match[2] . self::imageUrl($path) . $match[2];
            },
            $tag,
            1
        );
    }

    /**
     * Makes the smaller copies of an image that has none, for the next visits: one pasted into the editor
     * (pastedToFile), or whose copies couldn't be made when it was uploaded. Once the page is sent, and tried once per
     * image: the mark it leaves keeps an image GD can't read from being tried at every visit
     */
    private function makeCopies(string $file) : void
    {
        $upload = $this->upload;
        $mark = dirname($file) . '/sizes/' . basename($file) . '.tried';
        if (!$upload || is_file($mark)) {
            return;
        }
        $file = realpath($file) ?: $file;
        Background::defer(function () use ($upload, $file, $mark) {
            if (!is_dir(dirname($mark))) {
                @mkdir(dirname($mark), 0755, true);
            }
            // Fails if another visit got there first
            $handle = @fopen($mark, 'x');
            if (!$handle) {
                return;
            }
            fclose($handle);
            $upload->generateWidths($file);
            $upload->generateJxl($file);
        });
    }

    /**
     * URL of a file of www/images/. Spaces or commas in a file name would split a srcset entry
     */
    private static function imageUrl(string $path) : string
    {
        return '/images/' . implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * Publishes clean slug-named static files for about images (zero extra disk space via hardlinks, atomic updates,
     * versioned with ?v= for immutable caching), adds responsive srcset/sizes when a width attribute is present,
     * and collects matching JPEG XL sources for <picture><source type="image/jxl">.
     * @return array{0: string, 1: ?string, 2: ?string} [imgTag, jxlSrcset, jxlSizes]
     */
    private function optimizeImage(string $tag, ?string $sizes = null, ?string $label = null) : array
    {
        if (preg_match('/\bsrcset=/i', $tag)
            // Images of this site only: /images/..., ../../images/... (what the editor inserts) or https://rockfever.be/images/...
            || !preg_match('/\ssrc=(["\'])(?:https?:\/\/(?:www\.)?rockfever\.be)?[.\/]*images\/([^"\'?#]+)\1/i', $tag, $src)
        ) {
            return [$tag, null, null];
        }
        $path = rawurldecode($src[2]);
        $file = dirname(__DIR__, 3) . '/www/images/' . $path;
        if (str_contains($path, '..') || !is_file($file)) {
            return [$tag, null, null];
        }

        $isAbout = str_starts_with($path, 'about/') && !str_starts_with($path, 'about/media/');
        $slug = $isAbout ? $this->resolveSlug($label, $tag, $file) : null;

        $origExt = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($origExt === 'jpeg') {
            $origExt = 'jpg';
        }
        $origUrl = $slug !== null ? ($this->publishMedia($file, "$slug.$origExt") ?? self::imageUrl($path)) : self::imageUrl($path);
        if ($slug !== null && $origUrl !== self::imageUrl($path)) {
            $tag = preg_replace_callback(
                '/(\ssrc=)(["\'])[^"\']+\2/i',
                fn ($m) => $m[1] . $m[2] . $origUrl . $m[2],
                $tag,
                1
            ) ?? $tag;
        }

        $origJxl = Upload::getJxlPath($file);
        $origJxlUrl = null;
        if (is_file($origJxl)) {
            $origJxlUrl = $slug !== null
                ? ($this->publishMedia($origJxl, "$slug.jxl") ?? self::imageUrl($path . '.jxl'))
                : self::imageUrl($path . '.jxl');
        }

        // Only add srcset for images with a width attribute: without one, the srcset would change their displayed size
        if (!preg_match('/\swidth=["\']?(\d+)/i', $tag, $width)) {
            return [$tag, $origJxlUrl, null];
        }

        $candidates = [];
        $jxlCandidates = [];
        $info = pathinfo($file);
        $pattern = preg_replace('/[*?\[\]\\\\]/', '\\\\$0', $info['dirname'] . '/sizes/' . $info['filename']) . '-*.jpg';
        foreach (glob($pattern) ?: [] as $copy) {
            $size = substr(pathinfo($copy, PATHINFO_FILENAME), strlen($info['filename']) + 1);
            if (!ctype_digit($size)) {
                continue;
            }
            $w = (int) $size;
            $copyRelPath = dirname($path) . '/sizes/' . basename($copy);
            $copyUrl = $slug !== null
                ? ($this->publishMedia($copy, "$slug-$size.jpg") ?? self::imageUrl($copyRelPath))
                : self::imageUrl($copyRelPath);
            $candidates[$w] = $copyUrl . ' ' . $size . 'w';

            $copyJxl = Upload::getJxlPath($copy);
            if (is_file($copyJxl)) {
                $copyJxlUrl = $slug !== null
                    ? ($this->publishMedia($copyJxl, "$slug-$size.jxl") ?? self::imageUrl($copyRelPath . '.jxl'))
                    : self::imageUrl($copyRelPath . '.jxl');
                $jxlCandidates[$w] = $copyJxlUrl . ' ' . $size . 'w';
            }
        }

        if (!$candidates) {
            $this->makeCopies($file);
            return [$tag, $origJxlUrl, null];
        }

        ksort($candidates);
        [$originalWidth] = getimagesize($file) ?: [0];
        if ($originalWidth > max(array_keys($candidates))) {
            $candidates[$originalWidth] = $origUrl . ' ' . $originalWidth . 'w';
            if ($origJxlUrl !== null) {
                $jxlCandidates[$originalWidth] = $origJxlUrl . ' ' . $originalWidth . 'w';
            }
        }

        $resolvedSizes = $sizes ?? self::columnSizes((int) $width[1]);
        $tag = substr_replace(
            $tag,
            sprintf('<img srcset="%s" sizes="%s"', implode(', ', $candidates), $resolvedSizes),
            0,
            4
        );

        // Emit <source type="image/jxl"> only when every width has a JXL copy so small screens never download a larger size
        if (count($jxlCandidates) === count($candidates)) {
            ksort($jxlCandidates);
            return [$tag, implode(', ', $jxlCandidates), $resolvedSizes];
        }

        return [$tag, null, null];
    }

    /**
     * Publishes $source under www/images/about/media/$destName via an atomic hardlink (falling back to copy),
     * returning its cache-busted URL. Uses a single stat() call so steady-state page renders do zero file reads.
     */
    private function publishMedia(string $source, string $destName) : ?string
    {
        $srcStat = @stat($source);
        if ($srcStat === false) {
            return null;
        }
        $mediaDir = dirname(__DIR__, 3) . '/www/images/about/media';
        if (!is_dir($mediaDir) && !@mkdir($mediaDir, 0755, true)) {
            return null;
        }
        $dest = $mediaDir . '/' . $destName;
        $destStat = @stat($dest);
        $upToDate = $destStat !== false
            && ($destStat['ino'] === $srcStat['ino']
                || ($destStat['size'] === $srcStat['size'] && $destStat['mtime'] === $srcStat['mtime']));
        if (!$upToDate) {
            $tmp = $dest . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (!@link($source, $tmp)) {
                if (!@copy($source, $tmp)) {
                    @unlink($tmp);
                    return null;
                }
                @touch($tmp, $srcStat['mtime']);
            }
            if (!@rename($tmp, $dest)) {
                @unlink($tmp);
                return null;
            }
        }
        $version = sprintf('%08x', crc32(basename($source) . ':' . $srcStat['size'] . ':' . $srcStat['mtime']));
        return '/images/about/media/' . $destName . '?v=' . $version;
    }

    private function resolveSlug(?string $label, string $tag, string $file) : string
    {
        $raw = trim((string) $label);
        if ($raw === '' && preg_match('/\salt=(["\'])(.*?)\1/is', $tag, $alt)) {
            $raw = trim(html_entity_decode($alt[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if ($raw === '') {
            $raw = pathinfo($file, PATHINFO_FILENAME);
        }
        $base = self::slugify($raw);
        $key = realpath($file) ?: $file;
        $slug = $base;
        for ($i = 2; isset($this->usedSlugs[$slug]) && $this->usedSlugs[$slug] !== $key; $i++) {
            $slug = "$base-$i";
        }
        $this->usedSlugs[$slug] = $key;
        return $slug;
    }

    private static function slugify(string $text) : string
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
        return $slug !== '' ? $slug : 'image';
    }

    /**
     * Width of the home page's column (.home-content in www/css/style.css) by window width, as
     * [up to this window width, share of the window, plus pixels]: the container's 20px gutters on phones,
     * 85% then 70% of the window (.container in base.css), at most 880px
     */
    private const COLUMN = [[600, 1, -40], [992, 0.85, 0], [1257, 0.7, 0], [null, 0, 880]];

    /**
     * The sizes attribute of an image of the column: the width it is shown at, the column's but no wider than its
     * width attribute. Telling the browser 100vw made it pick a copy for the whole window, gutters included: the
     * 960px one for a photo shown 744 device pixels wide on a phone
     */
    private static function columnSizes(int $width) : string
    {
        $entries = [];
        $add = function (?int $upTo, string $size) use (&$entries) {
            // A size the same as the one before covers its range too
            if ($entries && end($entries)[1] === $size) {
                array_pop($entries);
            }
            $entries[] = [$upTo, $size];
        };
        $from = 0;
        foreach (self::COLUMN as [$upTo, $share, $pixels]) {
            if ($share === 0) {
                $add($upTo, $pixels <= $width ? $pixels . 'px' : $width . 'px');
                continue;
            }
            $column = $pixels < 0 ? sprintf('calc(%dvw - %dpx)', $share * 100, -$pixels) : round($share * 100) . 'vw';
            // Window width from which the column is wider than the image
            $wider = ($width - $pixels) / $share;
            if ($wider >= $upTo) {
                $add($upTo, $column);
            } elseif ($wider <= $from) {
                $add($upTo, $width . 'px');
            } else {
                $add((int) floor($wider), $column);
                $add($upTo, $width . 'px');
            }
            $from = $upTo;
        }
        $last = array_pop($entries);
        $sizes = array_map(fn ($entry) => sprintf('(max-width: %dpx) %s', $entry[0], $entry[1]), $entries);
        $sizes[] = $last[1];
        return implode(', ', $sizes);
    }

    public function statusToText(int $status)
    {
        $statusToText = [
            "<i class='mdi mdi-checkbox-blank-outline' aria-hidden='true'></i>",
            "<i class='mdi mdi-checkbox-marked green-text' aria-hidden='true'></i>",
            "<i class='mdi mdi-star amber-text' aria-hidden='true'></i>",
            "<i class='mdi mdi-numeric-positive-1' aria-hidden='true'></i>"
        ];
        return $statusToText[$status];
    }
}
