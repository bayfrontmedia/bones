<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Bones;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Application\Kernel\Bridge\RouterDispatcher;
use Bayfront\Bones\Application\Kernel\ClassDiscovery;
use Bayfront\Bones\Application\Kernel\Console\Commands\AboutBones;
use Bayfront\Bones\Application\Kernel\Console\Commands\AliasList;
use Bayfront\Bones\Application\Kernel\Console\Commands\CacheClear;
use Bayfront\Bones\Application\Kernel\Console\Commands\CacheList;
use Bayfront\Bones\Application\Kernel\Console\Commands\CacheSave;
use Bayfront\Bones\Application\Kernel\Console\Commands\ContainerList;
use Bayfront\Bones\Application\Kernel\Console\Commands\Down;
use Bayfront\Bones\Application\Kernel\Console\Commands\EventList;
use Bayfront\Bones\Application\Kernel\Console\Commands\FilterList;
use Bayfront\Bones\Application\Kernel\Console\Commands\InstallKey;
use Bayfront\Bones\Application\Kernel\Console\Commands\InstallService;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeCommand;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeController;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeEvent;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeException;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeFilter;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeKey;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeMigration;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeModel;
use Bayfront\Bones\Application\Kernel\Console\Commands\MakeService;
use Bayfront\Bones\Application\Kernel\Console\Commands\MigrateDown;
use Bayfront\Bones\Application\Kernel\Console\Commands\MigrateUp;
use Bayfront\Bones\Application\Kernel\Console\Commands\MigrationList;
use Bayfront\Bones\Application\Kernel\Console\Commands\RouteList;
use Bayfront\Bones\Application\Kernel\Console\Commands\ScheduleList;
use Bayfront\Bones\Application\Kernel\Console\Commands\ScheduleRun;
use Bayfront\Bones\Application\Kernel\Console\Commands\Up;
use Bayfront\Bones\Application\Kernel\Console\ConsoleApplication;
use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Application\Utilities\Constants;
use Bayfront\Bones\Exceptions\ConstantAlreadyDefinedException;
use Bayfront\Bones\Exceptions\ErrorException;
use Bayfront\Bones\Exceptions\Handler;
use Bayfront\Bones\Exceptions\HttpException;
use Bayfront\Bones\Exceptions\InvalidArgumentException;
use Bayfront\Bones\Exceptions\InvalidConfigurationException;
use Bayfront\Bones\Exceptions\ServiceException;
use Bayfront\Bones\Exceptions\UndefinedConstantException;
use Bayfront\Bones\Interfaces\BonesConstructorInterface;
use Bayfront\Bones\Interfaces\EventSubscriberInterface;
use Bayfront\Bones\Interfaces\ExceptionHandlerInterface;
use Bayfront\Bones\Interfaces\FilterSubscriberInterface;
use Bayfront\Container\Container;
use Bayfront\Container\ContainerException;
use Bayfront\Container\NotFoundException;
use Bayfront\CronScheduler\Cron;
use Bayfront\CronScheduler\FilesystemException;
use Bayfront\Encryptor\Encryptor;
use Bayfront\Encryptor\InvalidCipherException;
use Bayfront\Hooks\Hooks;
use Bayfront\HttpRequest\Request;
use Bayfront\HttpResponse\InvalidStatusCodeException;
use Bayfront\HttpResponse\Response;
use Bayfront\RouteIt\DispatchException;
use Bayfront\RouteIt\Router;
use Bayfront\SimplePdo\Db;
use Bayfront\SimplePdo\DbFactory;
use Bayfront\SimplePdo\Exceptions\ConfigurationException;
use Bayfront\SimplePdo\Exceptions\InvalidDatabaseException;
use Bayfront\SimplePdo\Exceptions\UnableToConnectException;
use Bayfront\TimeHelpers\Time;
use Bayfront\Veil\Veil;
use Dotenv\Dotenv;
use Exception;
use Throwable;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;

class Bones
{

    /**
     * Current Bones version.
     */
    public const VERSION = '5.5.0';

    /** @var Container */
    public static Container $container;

    /**
     * @param BonesConstructorInterface $constructor
     * @throws ConstantAlreadyDefinedException
     */
    public function __construct(BonesConstructorInterface $constructor)
    {

        Constants::define('BONES_START', microtime(true));
        Constants::define('APP_BASE_PATH', rtrim($constructor->getBasePath(), '/'));
        Constants::define('APP_PUBLIC_PATH', rtrim($constructor->getPublicPath(), '/'));

        // ------------------------- Create service container -------------------------

        self::$container = new Container();

    }

    /**
     * Include a file without exposing variables.
     *
     * @param string $file
     * @param Container $container
     * @return void
     * @noinspection PhpUnusedParameterInspection
     */
    protected function safeInclude(string $file, Container $container): void
    {
        include($file);
    }

    /**
     * Services to pass to the proper method based on interface.
     * startHttp, startCli
     *
     * @var array{scheduler?: Cron, db?: Db, router?: Router}
     */
    protected array $interface_services = [];

    /**
     * Start app.
     *
     * @param string $interface
     * @return void
     * @throws ConstantAlreadyDefinedException
     * @throws ContainerException
     * @throws DispatchException
     * @throws ErrorException
     * @throws InvalidCipherException
     * @throws InvalidConfigurationException
     * @throws InvalidStatusCodeException
     * @throws NotFoundException
     * @throws ServiceException
     * @throws UndefinedConstantException
     * @throws FilesystemException
     * @throws ConfigurationException
     * @throws InvalidDatabaseException
     * @throws UnableToConnectException
     * @throws Exception
     * @throws Throwable
     */
    public function start(string $interface): void
    {

        if ($interface !== App::INTERFACE_CLI && $interface !== App::INTERFACE_HTTP) {
            throw new InvalidConfigurationException('Unable to start: Invalid interface (' . $interface . ')');
        }

        $this->defineConstants($interface);

        // ------------------------- Response (required) -------------------------

        /*
         * Created before the exception handler is registered so a single
         * instance is used throughout the request.
         */

        $response = new Response();

        self::$container->set(Response::class, $response);
        self::$container->setAlias('response', Response::class);

        // ------------------------- Exception handler -------------------------

        /*
         * Registered as early as possible so exceptions thrown while loading
         * the environment are handled by Bones.
         */

        $this->registerExceptionHandler();

        // ------------------------- Load environment variables -------------------------

        $this->loadEnvironment();

        // ------------------------- Encryptor -------------------------

        /*
         * NOTE:
         *
         * This must be created and added to the container before the first
         * time App::getConfig() is used, as it may be needed to decrypt
         * cached config values.
         */

        $encryptor = $this->createEncryptor();

        // ------------------------- Runtime settings -------------------------

        $this->configureRuntime();

        // ------------------------- Error handler -------------------------

        /*
         * Registered after the environment and app config are loaded,
         * so PHP errors raised by them are not converted into exceptions.
         */

        $this->registerErrorHandler();

        // ------------------------- Check for required files and config -------------------------

        $this->validateApp();

        // ------------------------- Request -------------------------

        $this->configureRequest();

        // ------------------------- Events and filters (required) -------------------------

        $hooks = new Hooks();

        $events = new EventService($hooks);
        self::$container->set(EventService::class, $events);
        self::$container->setAlias('events', EventService::class);

        $filters = new FilterService($hooks);
        self::$container->set(FilterService::class, $filters);
        self::$container->setAlias('filters', FilterService::class);

        // ------------------------- End event on shutdown -------------------------

        $this->registerEndShutdown($events, $response);

        // ------------------------- Optional services -------------------------

        $this->registerOptionalServices();

        // ------------------------- First event -------------------------

        $events->doEvent('bones.start'); // Not accessible by app

        // ------------------------- Include bootstrap -------------------------

        $this->safeInclude(App::resourcesPath('/bootstrap.php'), self::$container);

        // ------------------------- Load event and filter subscriptions -------------------------

        $this->loadEventSubscriptions($events);

        $this->loadFilterSubscriptions($filters);

        // ------------------------- Bootstrap app -------------------------

        $events->doEvent('app.bootstrap', self::$container);

        if (App::getInterface() == App::INTERFACE_HTTP) {
            $this->startHttp($response, $events, $filters);
        } else if (App::getInterface() == App::INTERFACE_CLI) {
            $this->startCli($encryptor, $events, $filters);
        }

        // ------------------------- Shutdown -------------------------

        $this->doEndEvent($events, $response);

        // Report failed console commands to the calling process (e.g. cron, CI)

        if ($this->exit_code !== 0) {
            exit($this->exit_code);
        }

    }

    /**
     * Exit code of the console command.
     *
     * @var int
     */
    protected int $exit_code = 0;

    /**
     * Has the bones.end event been executed?
     *
     * @var bool
     */
    protected bool $has_ended = false;

    /**
     * Has an uncaught exception been passed to the exception handler?
     *
     * @var bool
     */
    protected bool $has_exception = false;

    /**
     * Execute the bones.end event, once per request.
     *
     * @param EventService $events
     * @param Response $response
     * @return void
     */
    protected function doEndEvent(EventService $events, Response $response): void
    {

        if ($this->has_ended) {
            return;
        }

        $this->has_ended = true; // Set first, in case a subscription exits or throws an exception

        $events->doEvent('bones.end', $response);

    }

    /**
     * Ensure the bones.end event is executed on redirects and after exceptions.
     *
     * Redirecting using the response (from the router, a controller, etc.) exits
     * once sent, so the end of the start method is never reached.
     *
     * Exception handlers may also exit once they have responded (e.g. Whoops),
     * so the end of the exception handler is never reached.
     *
     * @param EventService $events
     * @param Response $response
     * @return void
     */
    protected function registerEndShutdown(EventService $events, Response $response): void
    {

        register_shutdown_function(function () use ($events, $response) {

            $status = $response->getStatusCode()['code'];

            if ($this->has_exception || ($status >= 300 && $status < 400)) {
                $this->doEndEvent($events, $response);
            }

        });

    }

    /**
     * Define constants used by Bones.
     *
     * @param string $interface
     * @return void
     * @throws ConstantAlreadyDefinedException
     * @throws UndefinedConstantException
     */
    protected function defineConstants(string $interface): void
    {
        /** @var string $base_path */
        $base_path = Constants::get('APP_BASE_PATH');

        $bones_path = rtrim(dirname(__FILE__, 2), '/');

        Constants::define('APP_INTERFACE', $interface);
        Constants::define('APP_CONFIG_PATH', $base_path . '/config');
        Constants::define('APP_RESOURCES_PATH', $base_path . '/resources');
        Constants::define('APP_STORAGE_PATH', $base_path . '/storage');
        Constants::define('BONES_BASE_PATH', $bones_path);
        Constants::define('BONES_RESOURCES_PATH', $bones_path . '/resources');
        Constants::define('BONES_VERSION', self::VERSION);
    }

    /**
     * Load environment variables from .env file, if existing.
     *
     * @return void
     */
    protected function loadEnvironment(): void
    {
        if (file_exists(App::basePath('/.env'))) {
            Dotenv::createImmutable(App::basePath())->load();
        }
    }

    /**
     * Create the encryptor and add it to the container.
     *
     * @return Encryptor
     * @throws ContainerException
     * @throws InvalidCipherException
     * @throws InvalidConfigurationException
     */
    protected function createEncryptor(): Encryptor
    {

        $app_key = App::getEnv('APP_KEY');

        if (!is_string($app_key) || $app_key === '') {
            throw new InvalidConfigurationException('Unable to start: APP_KEY is missing');
        }

        $encryptor = new Encryptor($app_key);

        self::$container->set(Encryptor::class, $encryptor);
        self::$container->setAlias('encryptor', Encryptor::class);

        return $encryptor;

    }

    /**
     * Set timezone and error display settings.
     *
     * @return void
     */
    protected function configureRuntime(): void
    {

        // Timezone

        $timezone = App::getConfig('app.timezone', '');

        if (is_string($timezone) && Time::isTimezone($timezone)) {
            date_default_timezone_set($timezone);
        } else {
            date_default_timezone_set('UTC');
        }

        // Errors

        if (App::isDebug()) { // Show all errors

            error_reporting(E_ALL);
            ini_set('display_errors', '1');
            ini_set('display_startup_errors', '1');

        } else { // Never display errors outside debug mode

            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');

        }

    }

    /**
     * Check for required files and app config.
     *
     * @return void
     * @throws InvalidConfigurationException
     */
    protected function validateApp(): void
    {

        if (!file_exists(App::resourcesPath('/bootstrap.php'))) {
            throw new InvalidConfigurationException('Unable to start app: missing required file');
        }

        /** @var array<mixed> $config */
        $config = App::getConfig('app', []);

        if (Arr::isMissing($config, [
            'namespace',
            'key',
            'debug',
            'environment',
            'timezone'
        ])) {
            throw new InvalidConfigurationException('Unable to start app: invalid configuration');
        }

    }

    /**
     * Set the proxies and headers trusted to determine the client IP address and protocol.
     *
     * A NULL value (e.g. an undefined environment variable) uses the default, as passing NULL
     * trusted proxies to the request would trust forwarded headers from any client.
     *
     * @return void
     * @throws InvalidConfigurationException
     */
    protected function configureRequest(): void
    {

        $trusted_proxies = App::getConfig('app.request.trusted_proxies') ?? [];
        $ip_headers = App::getConfig('app.request.ip_headers') ?? ['X-Forwarded-For'];

        if (!is_array($trusted_proxies) || !is_array($ip_headers)) {
            throw new InvalidConfigurationException('Unable to start app: request.trusted_proxies and request.ip_headers must be arrays');
        }

        Request::setTrustedProxies(array_filter($trusted_proxies, 'is_string'), array_filter($ip_headers, 'is_string'));

    }

    /**
     * Add optional services (scheduler, database, router and Veil) to the container
     * when their config exists.
     *
     * @return void
     * @throws ConfigurationException
     * @throws ContainerException
     * @throws FilesystemException
     * @throws InvalidConfigurationException
     * @throws InvalidDatabaseException
     * @throws UnableToConnectException
     */
    protected function registerOptionalServices(): void
    {

        // ------------------------- Cron scheduler (optional) -------------------------

        if (is_array(App::getConfig('scheduler'))) {

            /** @var string $lock_file_path */
            $lock_file_path = App::getConfig('scheduler.lock_file_path', App::storagePath('/app/temp'));

            /** @var string $output_file */
            $output_file = App::getConfig('scheduler.output_file', App::storagePath('/app/cron/cron-' . date('Y-m-d') . '.txt'));

            if (!is_dir($lock_file_path)) { // Prevent Cron constructor from throwing an exception
                if (!mkdir($lock_file_path, 0755, true) && !is_dir($lock_file_path)) {
                    throw new InvalidConfigurationException('Unable to create scheduler lock file path');
                }
            }

            $this->interface_services['scheduler'] = new Cron($lock_file_path, $output_file);

            self::$container->set(Cron::class, $this->interface_services['scheduler']);
            self::$container->setAlias('scheduler', Cron::class);

        }

        // ------------------------- Database (optional) -------------------------

        if (is_array(App::getConfig('database'))) {

            $this->interface_services['db'] = DbFactory::create(App::getConfig('database'));

            self::$container->set(get_class($this->interface_services['db']), $this->interface_services['db']);
            self::$container->setAlias('db', get_class($this->interface_services['db']));

        }

        // ------------------------- Router (optional) -------------------------

        if (is_array(App::getConfig('router'))) {

            /** @var array{automapping_enabled?: bool, automapping_namespace?: string, automapping_route_prefix?: string, class_namespace?: string, files_root_path?: string, force_lowercase_url?: bool} $options */
            $options = App::getConfig('router');

            $this->interface_services['router'] = new Router($options);

            self::$container->set(Router::class, $this->interface_services['router']);
            self::$container->setAlias('router', Router::class);

        }

        // ------------------------- Veil (optional) -------------------------

        if (is_array(App::getConfig('veil'))) {

            self::$container->set(Veil::class, function () {
                /** @var array<string, string> $options */
                $options = App::getConfig('veil');

                return new Veil($options);
            });

            self::$container->setAlias('veil', Veil::class);

        }

    }

    /**
     * Register the uncaught exception handler.
     *
     * Exceptions listed below are thrown by the handler itself, not when registering it.
     *
     * @return void
     * @throws ContainerException
     * @throws InvalidStatusCodeException
     * @throws NotFoundException
     */
    protected function registerExceptionHandler(): void
    {

        set_exception_handler(function (Throwable $e) {

            $this->has_exception = true;

            if (self::$container->has(Response::class)) {

                /** @var Response $response */
                $response = self::$container->get(Response::class);

            } else {

                $response = new Response();

                self::$container->set(Response::class, $response);

            }

            /*
             * If an error status code has not yet been set,
             * set status code to default of 500.
             */

            if ($response->getStatusCode()['code'] < 400) {
                $response->setStatusCode(500); // Default status code
            }

            /*
             * Do bones.exception event
             *
             * Pass the exception and response as arguments to the event.
             *
             * The bones.end event is always last, so this is not executed for exceptions
             * thrown during or after it. The exception handler still responds to them.
             */

            if (self::$container->has(EventService::class)) {

                /** @var EventService $events */
                $events = self::$container->get(EventService::class);

                if (!$this->has_ended) {
                    $events->doEvent('bones.exception', $response, $e);
                }

            }

            /*
             * Search for the first available handler.
             *
             * This allows for an app-specific handler to override Bones,
             * and also ensures a handler will exist.
             */

            $handler = $this->resolveExceptionHandler();

            if ($handler !== null) {

                // Respond to exception

                $handler->respond($response, $e);

            } else {

                /*
                 * No handler existed.
                 * This should never happen, but accounted for out of the
                 * abundance of caution.
                 */

                if (App::isDebug()) {
                    echo '<h1>Error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h1>';
                } else {
                    echo '<h1>Error: An unexpected error occurred</h1>';
                }

            }

            if (isset($events)) {
                $this->doEndEvent($events, $response);
            }

        });

    }

    /**
     * Return the first available exception handler.
     * The app-specific handler is preferred, and is made using the container
     * so it may have dependencies injected.
     *
     * @return ExceptionHandlerInterface|null
     */
    protected function resolveExceptionHandler(): ?ExceptionHandlerInterface
    {

        /** @var string|null $namespace */
        $namespace = App::getConfig('app.namespace', 'App\\');

        $handler_classes = [
            rtrim((string)$namespace, '\\') . '\\Exceptions\\Handler',
            Handler::class
        ];

        foreach ($handler_classes as $class) {

            try {

                if (!class_exists($class)) {
                    continue;
                }

            } catch (Throwable) { // Error while autoloading
                continue;
            }

            try {
                $handler = self::$container->make($class);
            } catch (Throwable) { // Fall back to instantiating without dependencies
                try {
                    $handler = new $class();
                } catch (Throwable) {
                    continue;
                }
            }

            if ($handler instanceof ExceptionHandlerInterface) {
                return $handler;
            }

        }

        return null;

    }

    /**
     * Register the error handler, which converts PHP errors into exceptions.
     *
     * Deprecation notices are not converted into exceptions when
     * the app.throw_deprecations config value is FALSE.
     *
     * Exceptions listed below are thrown by the handler itself, not when registering it.
     *
     * @return void
     * @throws ErrorException
     */
    protected function registerErrorHandler(): void
    {

        set_error_handler(function (int $errno, string $errstr, string $errfile = '', int $errline = 0) {

            if (!(error_reporting() & $errno)) { // Suppressed using @ or not reported
                return false;
            }

            if (($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED)
                && App::getConfig('app.throw_deprecations', true) === false) {
                return false; // Use standard PHP error handler (e.g. log)
            }

            $message = self::getErrorName($errno) . ': ' . $errstr . ' in ' . $errfile . ' (line ' . $errline . ')';

            throw new ErrorException($message, $errno, new \ErrorException($errstr, 0, $errno, $errfile, $errline));

        });

    }

    /**
     * Return name of PHP error level.
     *
     * @param int $errno
     * @return string
     */
    protected static function getErrorName(int $errno): string
    {
        return match ($errno) {
            E_ERROR => 'ERROR',
            E_WARNING => 'WARNING',
            E_PARSE => 'PARSE',
            E_NOTICE => 'NOTICE',
            E_CORE_ERROR => 'CORE_ERROR',
            E_CORE_WARNING => 'CORE_WARNING',
            E_COMPILE_ERROR => 'COMPILE_ERROR',
            E_COMPILE_WARNING => 'COMPILE_WARNING',
            E_USER_ERROR => 'USER_ERROR',
            E_USER_WARNING => 'USER_WARNING',
            E_USER_NOTICE => 'USER_NOTICE',
            E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
            E_DEPRECATED => 'DEPRECATED',
            E_USER_DEPRECATED => 'USER_DEPRECATED',
            default => 'Unknown error'
        };
    }

    /**
     * @param Response $response
     * @param EventService $events
     * @param FilterService $filters
     * @return void
     * @throws ContainerException
     * @throws DispatchException
     * @throws HttpException
     * @throws InvalidStatusCodeException
     * @throws NotFoundException
     * @throws ServiceException
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    protected function startHttp(Response $response, EventService $events, FilterService $filters): void
    {

        $events->doEvent('app.http');

        // Check maintenance mode

        $down_file = App::storagePath('/bones/down.json');

        $contents = is_file($down_file) ? @file_get_contents($down_file) : false;

        if ($contents !== false) {

            $down = json_decode($contents, true);

            if (!is_array($down)) {
                $down = [];
            }

            if (!in_array(Request::getIp(), (array)Arr::get($down, 'allow', []), true)) {
                /** @var string|null $message */
                $message = Arr::get($down, 'message', '');

                App::abort(503, (string)$message);
            }

        }

        // Dispatch route

        if (isset($this->interface_services['router'])) {

            $dispatcher = new RouterDispatcher(self::$container, $events, $filters, $response, $this->interface_services['router']->resolve());
            $dispatcher->dispatchRoute();

        }

    }

    /**
     * @param Encryptor $encryptor
     * @param EventService $events
     * @param FilterService $filters
     * @return void
     * @throws ContainerException
     * @throws NotFoundException
     * @throws Exception
     */
    protected function startCli(Encryptor $encryptor, EventService $events, FilterService $filters): void
    {

        $console = new ConsoleApplication(function (Throwable $e) use ($events) {

            /** @var Response $response */
            $response = self::$container->get(Response::class);

            if ($response->getStatusCode()['code'] < 400) {
                $response->setStatusCode(500); // Same default as the exception handler
            }

            $events->doEvent('bones.exception', $response, $e);

        });

        /*
         * No need to add Application to container unless the app needs to interact with it
         * outside the app.cli event (see below).
         */

        // ------------------------- Load Bones commands -------------------------

        $console->addCommand(new AboutBones($filters));
        $console->addCommand(new AliasList(self::$container));
        $console->addCommand(new CacheClear());
        $console->addCommand(new CacheList($encryptor));
        $console->addCommand(new CacheSave($encryptor));
        $console->addCommand(new ContainerList(self::$container));
        $console->addCommand(new Down($events));
        $console->addCommand(new EventList($events));
        $console->addCommand(new FilterList($filters));
        $console->addCommand(new InstallKey());
        $console->addCommand(new InstallService());
        $console->addCommand(new MakeCommand());
        $console->addCommand(new MakeController());
        $console->addCommand(new MakeEvent());
        $console->addCommand(new MakeException());
        $console->addCommand(new MakeFilter());
        $console->addCommand(new MakeKey());
        $console->addCommand(new MakeModel());
        $console->addCommand(new MakeService());
        $console->addCommand(new Up($events));

        // Optional services

        if (isset($this->interface_services['scheduler'])) {

            $console->addCommand(new ScheduleList($this->interface_services['scheduler']));
            $console->addCommand(new ScheduleRun($this->interface_services['scheduler'], $events));
        }

        if (isset($this->interface_services['db'])) {

            $console->addCommand(new MakeMigration());
            $console->addCommand(new MigrateDown(self::$container, $filters, $this->interface_services['db']));
            $console->addCommand(new MigrateUp(self::$container, $filters, $this->interface_services['db']));
            $console->addCommand(new MigrationList($this->interface_services['db']));

        }

        if (isset($this->interface_services['router'])) {

            $console->addCommand(new RouteList($this->interface_services['router']));

        }

        // ------------------------- Load app commands -------------------------

        $this->loadAppCommands($console);

        // ------------------------- Run console -------------------------

        $console->setAutoExit(false);

        $events->doEvent('app.cli', $console);

        $exit_code = $console->run();

        // Values outside this range wrap around, so a failure could be reported as 0

        $this->exit_code = ($exit_code < 0 || $exit_code > 255) ? 255 : $exit_code;

    }

    /**
     * Load event subscriptions from all event subscribers.
     *
     * @param EventService $events
     * @return void
     * @throws ContainerException
     * @throws ServiceException
     * @throws NotFoundException
     */
    protected function loadEventSubscriptions(EventService $events): void
    {
        foreach (ClassDiscovery::get(ClassDiscovery::TYPE_EVENTS) as $class) {
            /** @var EventSubscriberInterface $subscriber */
            $subscriber = self::$container->make($class);

            $events->addSubscriptions($subscriber);
        }
    }

    /**
     * Load filter subscriptions from all filter subscribers.
     *
     * @param FilterService $filters
     * @return void
     * @throws ContainerException
     * @throws ServiceException
     * @throws NotFoundException
     */
    protected function loadFilterSubscriptions(FilterService $filters): void
    {
        foreach (ClassDiscovery::get(ClassDiscovery::TYPE_FILTERS) as $class) {
            /** @var FilterSubscriberInterface $subscriber */
            $subscriber = self::$container->make($class);

            $filters->addSubscriptions($subscriber);
        }
    }

    /**
     * Load app commands.
     *
     * @param Application $console
     * @return void
     * @throws ContainerException
     * @throws NotFoundException
     */
    protected function loadAppCommands(Application $console): void
    {
        foreach (ClassDiscovery::get(ClassDiscovery::TYPE_COMMANDS) as $class) {
            /** @var Command $command */
            $command = self::$container->make($class);

            $console->addCommand($command);
        }
    }

}
