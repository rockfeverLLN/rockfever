<?php
// Round-trip named routes through the same patterns the modules register for the site.
use Framework\Router;
use GuzzleHttp\Psr7\ServerRequest;

require dirname(__DIR__) . '/www/index.php';
if (!isset($app) || !$app instanceof Framework\App) {
    throw new RuntimeException('The site did not initialize');
}
foreach ($app->getModules() as $module) {
    $app->getContainer()->get($module);
}
$router = $app->getContainer()->get(Router::class);

foreach ([
    ['GET', 'calendar.event', ['date' => '2030-01-30'], '/calendrier/2030-01-30.ics'],
    ['HEAD', 'photos.file', ['id' => '42', 'size' => '960'], '/photos/42/960'],
    ['POST', 'admin.events.dates.edit', ['id' => '1'], '/admin/events/dates/1'],
    ['DELETE', 'admin.events.dates.delete', ['id' => '1'], '/admin/events/dates/1'],
    ['OPTIONS', '/mcp^OPTIONS', [], '/mcp'],
] as [$method, $name, $params, $path]) {
    $url = $router->generateUri($name, $params, ['q' => 'a b']);
    $match = $router->match(new ServerRequest($method, $url));
    if ($url !== "$path?q=a+b" || $match?->getName() !== $name || $match->getParams() !== $params) {
        throw new RuntimeException("Failed to generate or match $method $path");
    }
}
if ($router->match(new ServerRequest('GET', '/%61dmin'))?->getName() !== 'admin.dashboard'
    || $router->match(new ServerRequest('DELETE', '/photos/42/960')) !== null
) {
    throw new RuntimeException('Unexpected path decoding or HTTP method match');
}

foreach ([['id' => '42'], ['id' => '42', 'size' => '960px']] as $params) {
    try {
        $router->generateUri('photos.file', $params);
        throw new RuntimeException('Generated a photo URL with missing or invalid parameters');
    } catch (InvalidArgumentException $e) {
        // Expected: the URL would not match the route.
    }
}
echo "  ok   route matching and URL generation\n";
