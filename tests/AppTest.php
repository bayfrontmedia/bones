<?php

namespace Bayfront\Bones\Tests;

use Bayfront\Bones\Application\Utilities\App;
use Bayfront\Bones\Bones;
use Bayfront\Bones\Exceptions\HttpException;
use Bayfront\Bones\Exceptions\InvalidArgumentException;
use Bayfront\Container\NotFoundException;
use Bayfront\Encryptor\Encryptor;
use Bayfront\HttpResponse\Response;

class AppTest extends BonesTestCase
{

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBones();
    }

    protected function tearDown(): void
    {
        unset($_ENV['TEST_VALUE']);

        parent::tearDown();
    }

    public function testGetEnvConvertsTypes(): void
    {

        $this->assertSame('default', App::getEnv('TEST_VALUE', 'default'));
        $this->assertFalse(App::envHas('TEST_VALUE'));

        foreach (['true' => true, 'false' => false, 'null' => null, 'string' => 'string'] as $value => $expected) {

            $_ENV['TEST_VALUE'] = $value;

            $this->assertSame($expected, App::getEnv('TEST_VALUE', 'default'));
            $this->assertTrue(App::envHas('TEST_VALUE'));

        }

    }

    public function testGetConfig(): void
    {
        $this->assertSame('value', App::getConfig('nested.one.two'));
        $this->assertSame(['two' => 'value'], App::getConfig('nested.one'));
        $this->assertSame('default', App::getConfig('nested.missing', 'default'));
        $this->assertNull(App::getConfig('missing.key'));
        $this->assertSame('qa', App::environment());
        $this->assertFalse(App::isDebug());
    }

    public function testGetConfigUsesCache(): void
    {

        $encryptor = new Encryptor(str_repeat('ab', 32));

        App::set(Encryptor::class, $encryptor);

        $this->writeFile(App::storagePath('/bones/cache/config'), $encryptor->encryptString('{"nested":{"one":"cached"}}'));

        $this->assertSame('cached', App::getConfig('nested.one'));

    }

    public function testGetConfigUsesFilesWhenCacheIsInvalid(): void
    {

        App::set(Encryptor::class, new Encryptor(str_repeat('ab', 32)));

        $this->writeFile(App::storagePath('/bones/cache/config'), 'invalid');

        $this->assertSame('value', App::getConfig('nested.one.two'));

    }

    public function testPaths(): void
    {
        $this->assertSame($this->dir . '/file.php', App::basePath('file.php'));
        $this->assertSame($this->dir . '/public/file.php', App::publicPath('/file.php'));
        $this->assertSame($this->dir . '/config/', App::configPath());
        $this->assertSame($this->dir . '/storage/file.php', App::storagePath('/file.php'));
        $this->assertSame('', App::resourcesPath('/file.php')); // Not defined until started
    }

    public function testPasswordHash(): void
    {

        $hash = App::createPasswordHash('password', 'user-key');

        $this->assertTrue(App::isPasswordHashValid('password', 'user-key', $hash));
        $this->assertFalse(App::isPasswordHashValid('other', 'user-key', $hash));
        $this->assertFalse(App::isPasswordHashValid('password', 'other-key', $hash));

    }

    public function testCreateKey(): void
    {
        $this->assertSame(64, strlen(App::createKey()));
        $this->assertSame(32, strlen(App::createKey(16)));
        $this->assertNotSame(App::createKey(), App::createKey());
    }

    public function testIsDown(): void
    {

        $this->assertFalse(App::isDown());

        $this->writeFile(App::storagePath('/bones/down.json'), '{}');

        $this->assertTrue(App::isDown());

    }

    public function testAbort(): void
    {

        $response = new Response();

        App::set(Response::class, $response);

        try {
            App::abort(404, '', ['X-Test' => 'value'], 5);
        } catch (HttpException $e) {
            $this->assertSame('Not Found', $e->getMessage());
            $this->assertSame(5, $e->getCode());
        }

        $this->assertSame(404, $response->getStatusCode()['code']);

    }

    public function testAbortWithInvalidStatusCodeThrowsException(): void
    {

        App::set(Response::class, new Response());

        $this->expectException(InvalidArgumentException::class);

        App::abort(9999);

    }

    public function testAbortWithoutResponseThrowsException(): void
    {
        $this->expectException(InvalidArgumentException::class);

        App::abort(404);
    }

    public function testGetMissingServiceThrowsException(): void
    {
        $this->expectException(NotFoundException::class);

        App::get('missing');
    }

    public function testVersionMatchesChangelog(): void
    {
        $this->assertStringContainsString('## [' . Bones::VERSION . ']', $this->readFile(dirname(__DIR__) . '/CHANGELOG.md'));
    }

}
