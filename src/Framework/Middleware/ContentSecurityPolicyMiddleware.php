<?php
namespace Framework\Middleware;

use Framework\Renderer\RendererInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Lets a page run only the scripts it carries itself. Every request gets a random nonce ({{ csp_nonce }} in the
 * templates); a page whose HTML uses it gets a Content-Security-Policy that blocks every other script, so a script
 * slipped into a page can't run. The scripts those scripts add (script.js) are allowed by
 * 'strict-dynamic', which is how TinyMCE loads its plugins and language in the admin. So no onclick or onsubmit
 * attributes: those are blocked too (forms ask with data-confirm, script.js). Browsers apply this policy together with
 * www/.htaccess's
 */
class ContentSecurityPolicyMiddleware
{
    /**
     * @var RendererInterface
     */
    private $renderer;

    public function __construct(RendererInterface $renderer)
    {
        $this->renderer = $renderer;
    }

    public function __invoke(ServerRequestInterface $request, callable $next)
    {
        $nonce = base64_encode(random_bytes(16));
        $this->renderer->addGlobal('csp_nonce', $nonce);
        /** @var ResponseInterface $response */
        $response = $next($request);
        // Pages rendered from a string have no Content-Type yet: PHP sends text/html. Files and zips are left alone
        $type = $response->getHeaderLine('Content-Type') ?: 'text/html';
        if (!str_starts_with($type, 'text/html') || !str_contains((string) $response->getBody(), 'nonce="' . $nonce . '"')) {
            return $response;
        }
        // 'unsafe-inline' and https: are only for browsers too old for nonces: the others ignore both
        $policy = "script-src 'nonce-$nonce' 'strict-dynamic' 'report-sample' 'unsafe-inline' https:";
        // Only TinyMCE (/admin/about, /admin/values) and the door list's AJAX HTML (/admin/events/list) write raw HTML
        $path = $request->getUri()->getPath();
        $usesHtmlSink = str_starts_with($path, '/admin/about')
            || str_starts_with($path, '/admin/values')
            || str_starts_with($path, '/admin/events/list');
        if (!$usesHtmlSink) {
            $policy .= "; require-trusted-types-for 'script'; trusted-types 'none'";
        }
        return $response
            ->withAddedHeader('Content-Security-Policy', $policy)
            ->withHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }
}
