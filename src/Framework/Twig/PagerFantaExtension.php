<?php
namespace Framework\Twig;

use Framework\Router;
use Pagerfanta\Pagerfanta;
use Pagerfanta\View\TwitterBootstrap4View;

class PagerFantaExtension extends \Twig\Extension\AbstractExtension
{

    /**
     * @var Router
     */
    private $router;

    public function __construct(Router $router)
    {
        $this->router = $router;
    }

    public function getFunctions()
    {
        return [
            new \Twig\TwigFunction('paginate', [$this,'paginate'], ['is_safe' => ['html']])
        ];
    }

    /**
     * @param Pagerfanta $paginatedResults
     * @param string $route
     * @param array $routerParams
     * @param array $queryArgs
     * @return string
     */
    public function paginate(
        Pagerfanta $paginatedResults,
        string $route,
        array $routerParams = [],
        array $queryArgs = []
    ) : string {
        $view = new TwitterBootstrap4View();
        return $view->render($paginatedResults, function (int $page) use ($route, $routerParams, $queryArgs) {
            // The other arguments (how many per page…) stay from one page to the next
            $queryArgs['p'] = $page;
            return $this->router->generateUri($route, $routerParams, $queryArgs);
        }, [
            'prev_message'      => '<i class="mdi mdi-chevron-left" aria-hidden="true"></i>',
            'next_message'          => '<i class="mdi mdi-chevron-right" aria-hidden="true"></i>',
            'css_container_class'   => 'pagination center',
            'css_prev_class'        => '',
            'css_next_class'        => ''
        ]);
    }
}
