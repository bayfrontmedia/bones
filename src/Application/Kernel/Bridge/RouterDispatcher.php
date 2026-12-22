<?php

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
use ReflectionException;
use ReflectionMethod;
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
    protected array $route;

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
     * Does class exist with a public method (or __call) which can be dispatched to?
     *
     * @param string $class_name
     * @param string $method
     * @return bool
     * @throws ReflectionException
     */

    protected function isDispatchableMethod(string $class_name, string $method): bool
    {

        if (!class_exists($class_name)) {
            return false;
        }

        if (method_exists($class_name, $method)) {
            return (new ReflectionMethod($class_name, $method))->isPublic();
        }

        return method_exists($class_name, '__call');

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
     * @throws ReflectionException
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

            $this->response->redirect(Arr::get($route, 'destination', ''), Arr::get($route, 'status', 302));

            return true;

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
     * @param array $route
     * @return mixed
     * @throws ContainerException
     * @throws InvalidStatusCodeException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws ServiceException
     * @throws Throwable
     */

    protected function dispatchFallback(array $route): mixed
    {

        $status = (int)Arr::get($route, 'status', 404);
        $previous_status = $this->response->getStatusCode()['code'];

        $this->response->setStatusCode($status);
        http_response_code($status); // The destination may output without using the response

        try {

            return $this->dispatchDestination($route);

        } catch (HttpException $e) { // Status intentionally set (e.g. App::abort)

            throw $e;

        } catch (Throwable $e) {

            /*
             * Unexpected errors must not be reported using the fallback status,
             * so restore the previous status for the exception handler.
             */

            if ($this->response->getStatusCode()['code'] === $status) {
                $this->response->setStatusCode($previous_status);
            }

            throw $e;

        }

    }

    /**
     * Dispatch to the route destination.
     *
     * @param array $route
     * @return mixed
     * @throws ContainerException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws ServiceException
     */

    protected function dispatchDestination(array $route): mixed
    {

        if (Arr::get($route, 'type') == 'route' || Arr::get($route, 'type') == 'automap' || Arr::get($route, 'type') == 'fallback') {

            // ------------------------- Dispatch -------------------------

            // Callable

            if (is_callable(Arr::get($route, 'destination'))) {

                $this->events->doEvent('app.dispatch', $route);

                return call_user_func(Arr::get($route, 'destination', ''), $this->filters->doFilter('router.parameters', Arr::get($route, 'params', [])));

            }

            // Array - is_callable returns false when class has a constructor

            if (is_array(Arr::get($route, 'destination'))) {

                $dest = Arr::get($route, 'destination');

                if (isset($dest[0]) && isset($dest[1]) && method_exists($dest[0], $dest[1])) {

                    $controller = $this->container->make($dest[0]);
                    $method = $dest[1];

                    $this->events->doEvent('app.dispatch', $route);

                    return $controller->$method($this->filters->doFilter('router.parameters', Arr::get($route, 'params', [])));

                }

                throw new ServiceException('Router unable to dispatch: unknown array destination');

            }

            // File

            if (!is_string(Arr::get($route, 'destination'))) {
                throw new ServiceException('Router unable to dispatch: invalid destination');
            }

            if (str_starts_with(Arr::get($route, 'destination', ''), '@')) {

                $file = App::getConfig('router.files_root_path') . '/' . ltrim(Arr::get($route, 'destination', ''), '@');

                if (is_file($file)) {

                    $this->events->doEvent('app.dispatch', $route);

                    $this->safeInclude($file);

                    return true;

                }

                throw new ServiceException('Router unable to dispatch: file does not exist (' . $file . ')');

            }

            // Class:method

            $loc = explode(':', Arr::get($route, 'destination', ''), 2);

            if (isset($loc[1])) { // Dispatch to Class:method

                $class_namespace = rtrim((string)App::getConfig('router.class_namespace', ''), '\\');

                if ($class_namespace == ''
                    || str_starts_with(ltrim($loc[0], '\\'), $class_namespace . '\\')) {

                    $class_name = $loc[0];

                } else {

                    $class_name = $class_namespace . '\\' . $loc[0];

                }

                $method = $loc[1];

                if (!$this->isDispatchableMethod($class_name, $method)) {
                    throw new ServiceException('Router unable to dispatch: class method does not exist or is not public (' . $class_name . ':' . $method . ')');
                }

                $controller = $this->container->make($class_name);

                $this->events->doEvent('app.dispatch', $route);

                return $controller->$method($this->filters->doFilter('router.parameters', Arr::get($route, 'params', [])));

            }

            throw new ServiceException('Router unable to dispatch: invalid destination');

        }

        throw new ServiceException('Router unable to dispatch: unknown type');

    }

}