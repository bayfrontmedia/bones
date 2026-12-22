<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Bones\Application\Kernel\Bridge;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Exceptions\HttpException;
use Bayfront\Bones\Exceptions\ServiceException;
use Bayfront\Container\Container;
use Bayfront\Container\ContainerException;
use Bayfront\Container\NotFoundException;
use Bayfront\HttpResponse\InvalidStatusCodeException;
use Bayfront\HttpResponse\Response;
use Bayfront\RouteIt\DispatchException;
use Throwable;

/**
 * Used to dispatch a Route-It route using the service container.
 */
class RouterDispatcher
{

    protected Container $container;
    protected FilterService $filters;
    protected EventService $events;
    protected Response $response;
    /** @var array<mixed> */
    protected array $route;

    /**
     * @param Container $container
     * @param EventService $events
     * @param FilterService $filters
     * @param Response $response
     * @param array<mixed> $route
     */
    public function __construct(Container $container, EventService $events, FilterService $filters, Response $response, array $route)
    {
        $this->container = $container;
        $this->events = $events;
        $this->filters = $filters;
        $this->response = $response;
        $this->route = $route;
    }

    /**
     * Include a file without exposing variables.
     *
     * @param string $file
     * @return void
     */
    protected function safeInclude(string $file): void
    {
        include($file);
    }

    /**
     * Dispatch route.
     *
     * @return mixed
     * @throws DispatchException
     * @throws InvalidStatusCodeException
     * @throws ContainerException
     * @throws ServiceException
     * @throws NotFoundException
     * @throws Throwable
     */
    public function dispatchRoute(): mixed
    {

        $route = Arr::only($this->route, [
            'type',
            'destination',
            'status',
            'params'
        ]);

        if (Arr::get($route, 'type') == 'redirect') {

            $this->events->doEvent('app.dispatch', $route);

            // Sends the response and exits (bones.end is executed on shutdown)

            /** @var string $url */
            $url = Arr::get($route, 'destination', '');

            /** @var int $status */
            $status = Arr::get($route, 'status', 302);

            $this->response->redirect($url, $status);

        }

        if (Arr::get($route, 'type') == 'fallback') {
            return $this->dispatchFallback($route);
        }

        return $this->dispatchDestination($route);

    }

    /**
     * Dispatch fallback route using its HTTP status code (404).
     *
     * The status is set before dispatching, so it can be overridden by the destination
     * or by an app.dispatch event subscription.
     *
     * @param array<mixed> $route
     * @return mixed
     * @throws ContainerException
     * @throws InvalidStatusCodeException
     * @throws NotFoundException
     * @throws ServiceException
     * @throws Throwable
     */
    protected function dispatchFallback(array $route): mixed
    {

        /** @var int $status */
        $status = Arr::get($route, 'status', 404);
        $previous_status = $this->response->getStatusCode()['code'];

        $this->response->setStatusCode($status);

        if (!headers_sent()) {
            http_response_code($status); // The destination may output without using the response
        }

        try {

            return $this->dispatchDestination($route);

        } catch (Throwable $e) {

            /*
             * Unexpected errors must not be reported using the fallback status,
             * so restore the previous status for the exception handler.
             *
             * The status of an HttpException is set intentionally (e.g. App::abort),
             * so it is not changed.
             */

            if (!$e instanceof HttpException
                && $this->response->getStatusCode()['code'] === $status) {
                $this->response->setStatusCode($previous_status);
            }

            throw $e;

        }

    }

    /**
     * Dispatch to the route destination.
     *
     * @param array<mixed> $route
     * @return mixed
     * @throws ContainerException
     * @throws NotFoundException
     * @throws ServiceException
     */
    protected function dispatchDestination(array $route): mixed
    {

        if (Arr::get($route, 'type') == 'route' || Arr::get($route, 'type') == 'automap' || Arr::get($route, 'type') == 'fallback') {

            // ------------------------- Dispatch -------------------------

            $destination = Arr::get($route, 'destination');

            // Callable

            if (is_callable($destination)) {

                $this->events->doEvent('app.dispatch', $route);

                return call_user_func($destination, $this->filters->doFilter('router.parameters', Arr::get($route, 'params', [])));

            }

            // Array - is_callable returns false when class has a constructor

            if (is_array($destination)) {

                /** @var array{0?: string, 1?: string} $dest */
                $dest = $destination;

                if (isset($dest[0]) && isset($dest[1]) && method_exists($dest[0], $dest[1])) {

                    $controller = $this->container->make($dest[0]);
                    $method = $dest[1];

                    $this->events->doEvent('app.dispatch', $route);

                    return $controller->$method($this->filters->doFilter('router.parameters', Arr::get($route, 'params', [])));

                }

                throw new ServiceException('Router unable to dispatch: unknown array destination');

            }

            // File

            if (!is_string($destination)) {
                throw new ServiceException('Router unable to dispatch: invalid destination');
            }

            if (str_starts_with($destination, '@')) {

                /** @var string|null $files_root_path */
                $files_root_path = App::getConfig('router.files_root_path');

                $file = $files_root_path . '/' . ltrim($destination, '@');

                if (is_file($file)) {

                    $this->events->doEvent('app.dispatch', $route);

                    $this->safeInclude($file);

                    return true;

                }

                throw new ServiceException('Router unable to dispatch: file does not exist (' . $file . ')');

            }

            // Class:method

            $loc = explode(':', $destination, 2);

            if (isset($loc[1])) { // Dispatch to Class:method

                /** @var string|null $class_namespace */
                $class_namespace = App::getConfig('router.class_namespace', '');
                $class_namespace = rtrim((string)$class_namespace, '\\');

                /*
                 * A class which exists in a namespace that only shares a prefix
                 * (e.g. App\ControllersV2) is already fully namespaced.
                 */

                if ($class_namespace == ''
                    || str_starts_with(ltrim($loc[0], '\\'), $class_namespace . '\\')
                    || (str_starts_with($loc[0], $class_namespace) && class_exists($loc[0]))) {

                    $class_name = $loc[0];

                } else {

                    $class_name = $class_namespace . '\\' . $loc[0];

                }

                $method = $loc[1];

                $controller = $this->container->make($class_name);

                $this->events->doEvent('app.dispatch', $route);

                return $controller->$method($this->filters->doFilter('router.parameters', Arr::get($route, 'params', [])));

            }

            throw new ServiceException('Router unable to dispatch: invalid destination');

        }

        throw new ServiceException('Router unable to dispatch: unknown type');

    }

}