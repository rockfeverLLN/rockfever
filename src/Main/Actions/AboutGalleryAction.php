<?php
/**.
 * User: Nicolas van de Walle
 * Date: 23-Aug-18
 * Time: 11:08
 */

namespace App\Main\Actions;

use App\Main\AboutUpload;
use Framework\Actions\FormAction;
use Framework\Database\Table;
use Framework\Renderer\RendererInterface;
use Framework\Router;
use Framework\Session\FlashService;
use Psr\Http\Message\ServerRequestInterface as Request;

class AboutGalleryAction extends FormAction
{
    public $messages = [
        'edit'  =>  'L\'image a bien été uploadée. Voici son URL : '
    ];

    protected $viewPath = "@main/admin/about/gallery";
    /**
     * @var AboutUpload
     */
    private $aboutUpload;

    public function __construct(
        RendererInterface $renderer,
        Router $router,
        Table $table,
        FlashService $flash,
        AboutUpload $aboutUpload
    ) {
        parent::__construct($renderer, $router, $table, $flash);
        $this->aboutUpload = $aboutUpload;
    }

    public function index(Request $request): string
    {
        $folder = dirname(dirname(dirname(__DIR__))) . "/www/images/about";
        // Only source images: not ., .., subfolders (sizes/, pasted/, media/) or generated .jxl/.nojxl sidecars
        $images = array_values(array_filter(scandir($folder) ?: [], function (string $image) use ($folder): bool {
            return is_file("$folder/$image")
                && in_array(strtolower(pathinfo($image, PATHINFO_EXTENSION)), AboutUpload::EXTENSIONS, true);
        }));
        natcasesort($images);
        return $this->renderer->render($this->viewPath . '/index', compact("images"));
    }

    public function edit(Request $request)
    {
        $validator = $this->getValidator($request);
        if ($validator->isValid()) {
            $body = $request->getParsedBody();
            $name = is_array($body) ? trim((string) ($body['name'] ?? '')) : '';
            $image = $this->aboutUpload->upload($request->getUploadedFiles()['image'], null, $name !== '' ? $name : null);
            if ($image === null) {
                $this->flash->error("L'image n'est pas valide");
            } else {
                $image = htmlspecialchars($image, ENT_QUOTES);
                $this->flash->success(
                    '<button type="button" class="btn-floating right waves-effect waves-light red" aria-label="Copier l’adresse" ' .
                    'data-clipboard-text="/images/about/'.$image.'">' .
                    '<i class="mdi mdi-content-copy" aria-hidden="true"></i>' .
                    '</button>' .
                    $this->messages['edit'] . "/images/about/" . $image
                );
            }
        } else {
            $this->flash->error("L'image n'est pas valide");
        }

        return $this->redirect('admin.about.gallery');
    }

    protected function getValidator(Request $request)
    {
        return parent::getValidator($request)->uploaded('image');
    }
}
