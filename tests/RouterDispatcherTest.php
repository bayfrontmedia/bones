<?php

namespace Bayfront\Bones\Tests;

use Bayfront\Bones\Application\Kernel\Bridge\RouterDispatcher;
use Bayfront\Bones\Application\Services\Events\EventService;
use Bayfront\Bones\Application\Services\Filters\FilterService;
use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Exceptions\HttpException;
use Bayfront\Bones\Exceptions\ServiceException;
use Bayfront\Bones\Tests\Fixtures\Controllers\Example;
use Bayfront\Bones\Tests\Fixtures\ControllersV2\Example as ExampleV2;
use Bayfront\Container\ContainerException;
use Bayfront\Hooks\Hooks;
use Bayfront\HttpResponse\Response;
use Error;
use RuntimeException;

class RouterDispatcherTest extends BonesTestCase
{

    private Response $response;

    protected function setUp(): void
    {

        parent::setUp();

        $this->createBones();

        $this->response = new Response();

        App::set(Response::class, $this->response);

        $this->writeFile(App::configPath('/router.php'), '<?php return ' . var_export([
                'class_namespace' => __NAMESPACE__ . '\\Fixtures\\Controllers',
                'files_root_path' => $this->dir
            ], true) . ';');

    }

    private function dispatch(mixed $destination, string $type = 'route'): mixed
    {

        $hooks = new Hooks();

        $dispatcher = new RouterDispatcher(App::getContainer(), new EventService($hooks), new FilterService($hooks), $this->response, [
            'type' => $type,
            'destination' => $destination,
            'params' => ['id' => 5],
            'status' => $type === 'fallback' ? 404 : 200
        ]);

        return $dispatcher->dispatchRoute();

    }

    public function testDispatch(): void
    {

        $expected = Example::class . ':5';

        $this->assertSame($expected, $this->dispatch('Example:index'));
        $this->assertSame($expected, $this->dispatch(Example::class . ':index'));
        $this->assertSame($expected, $this->dispatch('\\' . Example::class . ':index'));
        $this->assertSame($expected, $this->dispatch([Example::class, 'index']));
        $this->assertSame(['id' => 5], $this->dispatch(fn(array $params): array => $params));

    }

    public function testDispatchToNamespaceSharingPrefix(): void
    {
        $this->assertSame(ExampleV2::class . ':5', $this->dispatch(ExampleV2::class . ':index'));
    }

    public function testDispatchToFile(): void
    {

        $this->writeFile($this->dir . '/page.php', 'page');

        $this->expectOutputString('page');

        $this->assertTrue($this->dispatch('@page.php'));

    }

    public function testDispatchToMissingFileThrowsException(): void
    {
        $this->expectException(ServiceException::class);

        $this->dispatch('@missing.php');
    }

    /**
     * @dataProvider invalidDestinations
     */
    public function testDispatchToInvalidDestinationThrowsException(mixed $destination): void
    {
        $this->expectException(ServiceException::class);

        $this->dispatch($destination);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function invalidDestinations(): array
    {
        return [
            'string' => ['invalid'],
            'array' => [['Missing', 'index']],
            'integer' => [5]
        ];
    }

    public function testDispatchToInvalidTypeThrowsException(): void
    {
        $this->expectException(ServiceException::class);

        $this->dispatch('Example:index', 'invalid');
    }

    public function testDispatchToMissingClassThrowsException(): void
    {
        $this->expectException(ContainerException::class);

        $this->dispatch('Missing:index');
    }

    public function testDispatchToMissingMethodThrowsError(): void
    {
        $this->expectException(Error::class);

        $this->dispatch('Example:missing');
    }

    public function testDispatchToProtectedMethodThrowsError(): void
    {
        $this->expectException(Error::class);

        $this->dispatch('Example:hidden');
    }

    public function testFallbackStatus(): void
    {

        $this->dispatch(fn(): bool => true, 'fallback');

        $this->assertSame(404, $this->response->getStatusCode()['code']);

        $this->dispatch(fn(): Response => $this->response->setStatusCode(200), 'fallback');

        $this->assertSame(200, $this->response->getStatusCode()['code']);

    }

    public function testFallbackStatusWhenExceptionIsThrown(): void
    {

        try {
            $this->dispatch(fn() => throw new RuntimeException(), 'fallback');
            $this->fail('Exception was not thrown');
        } catch (RuntimeException) {
            $this->assertSame(200, $this->response->getStatusCode()['code']);
        }

    }

    public function testFallbackStatusWhenAborted(): void
    {

        try {
            $this->dispatch(fn() => App::abort(404), 'fallback');
            $this->fail('Exception was not thrown');
        } catch (HttpException) {
            $this->assertSame(404, $this->response->getStatusCode()['code']);
        }

    }

}
