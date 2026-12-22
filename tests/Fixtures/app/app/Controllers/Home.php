<?php

namespace App\Controllers;

use App\Models\Example as ExampleModel;
use App\Services\Example as ExampleService;
use Bayfront\Bones\Abstracts\Controller;
use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\HttpResponse\Response;
use RuntimeException;

class Home extends Controller
{

    public function __construct(EventService $events, protected Response $response, protected ExampleModel $model, protected ExampleService $service)
    {
        parent::__construct($events);
    }

    public function index(): void
    {
        echo 'home';
    }

    public function throwException(): void
    {
        throw new RuntimeException('Controller <b>exception</b>');
    }

    public function abort(): void
    {
        App::abort(403, 'Not allowed');
    }

    public function redirect(): void
    {
        $this->response->redirect('https://www.example.com');
    }

    public function exit(): void
    {
        exit;
    }

}
