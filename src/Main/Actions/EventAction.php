<?php
namespace App\Main\Actions;

use App\Events\Entity\Dancer;
use App\Events\Table\DancerTable;
use App\Events\Table\EventTable;
use App\Main\Calendar;
use Framework\Actions\FormAction;
use Framework\Database\NoRecordException;
use Framework\Renderer\RendererInterface;
use Framework\Router;
use Framework\Session\FlashService;
use Framework\SpamGuard;
use Psr\Http\Message\ServerRequestInterface;

class EventAction extends FormAction
{

    protected $viewPath = '@main';

    protected $messages = [
        'create'=>  "Ton inscription a bien été enregistrée"
    ];

    // Sign-ups a visitor can send in an hour: enough to put a group of friends on the list
    const MAX_SIGN_UPS = 15;
    const MAX_SIGN_UPS_DELAY = 3600;
    // Extra friends a visitor can add alongside themselves in one form submission
    const MAX_GUESTS = 7;
    /**
     * @var DancerTable
     */
    private $dancerTable;

    /**
     * HomeAction constructor.
     * @param RendererInterface $renderer
     * @param Router $router
     * @param EventTable $eventTable
     * @param FlashService $flash
     * @param DancerTable $dancerTable
     * @param Calendar $calendar
     * @param SpamGuard $spamGuard
     */
    public function __construct(
        RendererInterface $renderer,
        Router $router,
        EventTable $eventTable,
        FlashService $flash,
        DancerTable $dancerTable,
        private Calendar $calendar,
        private SpamGuard $spamGuard
    ) {
        parent::__construct($renderer, $router, $eventTable, $flash);
        $this->dancerTable = $dancerTable;
    }

    /**
     * @param ServerRequestInterface $request
     * @return string
     */
    public function index(ServerRequestInterface $request) : string
    {
        return $this->render();
    }

    public function edit(ServerRequestInterface $request)
    {
        // The next soirée's sign-up, as every page shows it (Calendar): NextEventMiddleware made sure there is one
        if ($this->calendar->getNext()['registration']['status'] !== Calendar::REGISTRATION_OPEN) {
            $this->flash->error("Les inscriptions à cette soirée ne sont pas ouvertes");
            return $this->redirect('event');
        }
        if ($this->spamGuard->isBot($request)) {
            $this->flash->success($this->messages['create']);
            return $this->redirect('event');
        }

        $submitted = $this->extractSubmitted($request);
        $error = $this->validateSubmitted($submitted);

        if ($error !== null) {
            $this->flash->error($error);
            return $this->render($submitted);
        }

        $people = $this->uniquePeople($submitted);
        $count = count($people);

        if ($this->spamGuard->isTooMany($request, 'sign-up', self::MAX_SIGN_UPS, self::MAX_SIGN_UPS_DELAY, $count)) {
            $this->flash->error("Tu as déjà fait beaucoup d'inscriptions : réessaie dans une heure.");
            return $this->render($submitted);
        }

        $this->spamGuard->sent($request, 'sign-up', self::MAX_SIGN_UPS_DELAY, $count);
        $eventId = $this->calendar->getNext()['event']->id;
        foreach ($people as $person) {
            try {
                $this->dancerTable->findDuplicates($person['firstname'], $person['lastname'], $eventId);
            } catch (NoRecordException $e) {
                $this->dancerTable->insert([
                    'firstname' => $person['firstname'],
                    'lastname'  => $person['lastname'],
                    'event_id'  => $eventId,
                ]);
            }
        }

        $this->flash->success($count === 1
            ? $this->messages['create']
            : sprintf("Les %d inscriptions ont bien été enregistrées", $count));
        $this->flash->event('sign_up');
        $this->flash->set('sign_up_count', (string) $count);
        $this->flash->set('sign_up_names', implode("\n", array_map(
            fn (array $person) => $person['firstname'] . ' ' . $person['lastname'],
            $people
        )));
        return $this->redirect('event');
    }

    /**
     * @param array{firstname: string, lastname: string, guests: array<int, array{firstname: string, lastname: string}>}|null $submitted
     */
    private function render(?array $submitted = null) : string
    {
        $soiree = $this->calendar->getNext();
        $maxGuests = self::MAX_GUESTS;
        return $this->renderer->render($this->viewPath . '/event', compact('soiree', 'maxGuests', 'submitted'));
    }

    /**
     * @return array{firstname: string, lastname: string, guests: array<int, array{firstname: string, lastname: string}>}
     */
    private function extractSubmitted(ServerRequestInterface $request) : array
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        $guests = [];
        if (isset($body['guests']) && is_array($body['guests'])) {
            foreach ($body['guests'] as $guest) {
                if (!is_array($guest)) {
                    continue;
                }
                $firstname = $this->normalizeName($guest['firstname'] ?? '');
                $lastname = $this->normalizeName($guest['lastname'] ?? '');
                if ($firstname === '' && $lastname === '') {
                    continue;
                }
                $guests[] = [
                    'firstname' => $firstname,
                    'lastname'  => $lastname,
                ];
            }
        }

        return [
            'firstname' => $this->normalizeName($body['firstname'] ?? ''),
            'lastname'  => $this->normalizeName($body['lastname'] ?? ''),
            'guests'    => $guests,
        ];
    }

    /**
     * @param array{firstname: string, lastname: string, guests: array<int, array{firstname: string, lastname: string}>} $submitted
     */
    private function validateSubmitted(array $submitted) : ?string
    {
        if (count($submitted['guests']) > self::MAX_GUESTS) {
            return sprintf("Tu peux inscrire au maximum %d personnes à la fois.", self::MAX_GUESTS + 1);
        }

        $primaryValid = $this->isValidPerson($submitted['firstname'], $submitted['lastname']);
        if (!$primaryValid && empty($submitted['guests'])) {
            return "Tu n'as pas complété ton prénom et ton nom correctement";
        }
        if (!$primaryValid) {
            return "Complète correctement le prénom et le nom de chaque personne.";
        }

        foreach ($submitted['guests'] as $guest) {
            if (!$this->isValidPerson($guest['firstname'], $guest['lastname'])) {
                return "Complète correctement le prénom et le nom de chaque personne.";
            }
        }

        return null;
    }

    /**
     * @param array{firstname: string, lastname: string, guests: array<int, array{firstname: string, lastname: string}>} $submitted
     * @return array<int, array{firstname: string, lastname: string}>
     */
    private function uniquePeople(array $submitted) : array
    {
        $all = array_merge(
            [['firstname' => $submitted['firstname'], 'lastname' => $submitted['lastname']]],
            $submitted['guests']
        );
        $unique = [];
        $seen = [];
        foreach ($all as $person) {
            $key = mb_strtolower($person['firstname']) . "\0" . mb_strtolower($person['lastname']);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $person;
            }
        }
        return $unique;
    }

    private function isValidPerson(string $firstname, string $lastname) : bool
    {
        return $firstname !== ''
            && $lastname !== ''
            && mb_strlen($firstname) <= 100
            && mb_strlen($lastname) <= 100;
    }

    /**
     * @param mixed $value
     */
    private function normalizeName($value) : string
    {
        if (!is_string($value)) {
            return '';
        }
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    protected function getNewEntity()
    {
        $dancer = new Dancer();
        return $dancer;
    }
}
