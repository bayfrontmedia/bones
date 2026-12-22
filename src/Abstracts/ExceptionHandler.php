<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Bones\Abstracts;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Container\ContainerException;
use Bayfront\Container\NotFoundException;
use Bayfront\HttpRequest\Request;
use Bayfront\HttpResponse\Response;
use Throwable;
use Whoops\Handler\PlainTextHandler;
use Whoops\Handler\PrettyPageHandler;
use Whoops\Run;

/**
 * This class defines the default ways in which Bones
 * reports and responds to uncaught exceptions.
 *
 * These methods are executed by calling parent::method()
 * from within the Exceptions\Handler class.
 */
abstract class ExceptionHandler
{

    /**
     * Get array of data describing the exception.
     *
     * @param Response $response
     * @param Throwable $e
     * @return array<string, mixed>
     */
    protected function getDataArray(Response $response, Throwable $e): array
    {

        $message = $e->getMessage();

        $status_code_arr = $response->getStatusCode();

        /*
         * Optionally hide messages of server errors (5xx) outside debug mode,
         * as they may contain sensitive information.
         */

        if (!App::isDebug()
            && App::getConfig('app.hide_exception_messages', false) === true
            && $status_code_arr['code'] >= 500) {
            $message = $status_code_arr['phrase'];
        }

        $data = [
            'success' => false,
            'error' => [
                'status' => (string)$status_code_arr['code'],
                'error' => $status_code_arr['phrase'],
                'message' => $message,
                'type' => get_class($e),
                'code' => (string)$e->getCode(),
                'path' => (App::getInterface() == App::INTERFACE_HTTP) ? Request::getRequest(Request::PART_PATH) : '',
                'timestamp' => date('c')
            ]
        ];

        if (App::isDebug()) {

            $data['meta']['exception'] = [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace_as_string' => $e->getTraceAsString(),
                'trace' => $e->getTrace()
            ];

            $previous = $e->getPrevious();

            if (null !== $previous) {

                $data['meta']['previous'] = [
                    'type' => get_class($previous),
                    'file' => $previous->getFile(),
                    'line' => $previous->getLine(),
                    'trace_as_string' => $previous->getTraceAsString(),
                    'trace' => $previous->getTrace()
                ];

            }

            $data['meta']['bones'] = [
                'version' => App::getBonesVersion(),
                'debug' => 'true',
                'environment' => App::environment(),
                'elapsed_secs' => App::getElapsedTime()
            ];

        }

        return $data;

    }

    /**
     * Create response body.
     *
     * @param array<mixed> $data
     * @return string
     */
    protected function bodyAsText(array $data): string
    {

        // Escape exception messages

        $e = function (mixed $value): string {
            /** @var scalar|null $value */
            return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };

        $body = '<h1>&#x1F6A7; Error: ' . $e(Arr::get($data, 'error.message')) . '</h1><ul>';

        $body .= '<li><strong>Status:</strong> ' . $e(Arr::get($data, 'error.status')) . '</li>';

        $body .= '<li><strong>Phrase:</strong> ' . $e(Arr::get($data, 'error.error')) . '</li>';

        $body .= '<li><strong>Message:</strong> ' . $e(Arr::get($data, 'error.message')) . '</li>';

        $body .= '<li><strong>Code:</strong> ' . $e(Arr::get($data, 'error.code')) . '</li>';

        $body .= '<li><strong>Timestamp:</strong> ' . $e(Arr::get($data, 'error.timestamp')) . '</li>';

        $body .= '</ul>';

        return $body;

    }

    /**
     * Respond to exception.
     *
     * @param Response $response
     * @param Throwable $e
     *
     * @return void
     * @throws NotFoundException
     * @throws ContainerException
     */

    public function respond(Response $response, Throwable $e): void
    {

        if (App::getInterface() == App::INTERFACE_CLI) {

            // Whoops

            $run = new Run;
            $handler = new PlainTextHandler;

            $run->pushHandler($handler);
            $run->handleException($e);

            return;

        }

        // Interface = HTTP

        $data = $this->getDataArray($response, $e);

        // Send response

        if (Request::wantsJson()) { // Send response as JSON

            $response->sendJson($data);

        } else { // Send response as text

            if (App::isDebug()) {

                $run = new Run;

                $handler = new PrettyPageHandler;

                /** @var array<mixed> $error_data */
                $error_data = Arr::get($data, 'error', []);

                /** @var array<mixed> $bones_data */
                $bones_data = Arr::get($data, 'meta.bones', []);

                $handler->addDataTable('Error', $error_data);

                $handler->addDataTable('Bones', $bones_data);

                $handler->setPageTitle('Error: ' . $e->getMessage());

                $run->pushHandler($handler);

                $run->sendHttpCode($response->getStatusCode()['code']);

                $run->handleException($e);

            } else { // Not in debug mode

                // Attempt to route to controller

                /** @var string|null $app_namespace */
                $app_namespace = App::getConfig('app.namespace', 'App\\');

                $class_name = rtrim((string)$app_namespace, '\\') . '\Controllers\Errors';

                /** @var string|null $router_namespace */
                $router_namespace = App::getConfig('router.class_namespace');

                if ($router_namespace) { // Router is installed - use its namespace

                    $class_name = $router_namespace . '\Errors';

                }

                /** @var string $status */
                $status = Arr::get($data, 'error.status');

                $method = 'error' . $status;

                if (method_exists($class_name, $method)) {

                    $container = App::getContainer();

                    $controller = $container->make($class_name);

                    $controller->$method($data);

                    return;

                }

                // Unable to route to controller

                $response->setBody($this->bodyAsText(Arr::except($data, 'meta')))->send();

            }

        }

    }

}