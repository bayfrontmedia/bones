<?php

namespace Bayfront\Bones\Tests;

class HttpTest extends BonesTestCase
{

    public function testController(): void
    {

        $result = $this->runHttp('/');

        $this->assertSame('home', $result['output']);
        $this->assertSame(0, $result['code']);
        $this->assertSame([
            'app.bootstrap',
            'app.http',
            'app.model',
            'app.service',
            'app.controller',
            'app.dispatch',
            'bones.end'
        ], $result['events']);

    }

    /**
     * @dataProvider responses
     * @param array<int, string> $events
     */
    public function testResponse(string $path, string $status, array $events): void
    {

        foreach (['0', '1'] as $debug) {

            $result = $this->runHttp($path, ['TEST_DEBUG' => $debug]);

            $this->assertSame($status, $result['status']);
            $this->assertSame($events, array_values(array_filter($result['events'], function (string $event): bool {
                return str_starts_with($event, 'bones.');
            })));

        }

    }

    /**
     * @return array<string, array{string, string, array<int, string>}>
     */
    public function responses(): array
    {
        return [
            'fallback' => ['/missing', '404', ['bones.end']],
            'exception' => ['/throw', '500', ['bones.exception', 'bones.end']],
            'abort' => ['/abort', '403', ['bones.exception', 'bones.end']],
            'response redirect' => ['/redirect', '302', ['bones.end']],
            'router redirect' => ['/router-redirect', '301', ['bones.end']],
            'exit' => ['/exit', '', []]
        ];
    }

    public function testExceptionMessageIsEscaped(): void
    {

        $output = $this->runHttp('/throw')['output'];

        $this->assertStringContainsString('Controller &lt;b&gt;exception&lt;/b&gt;', $output);
        $this->assertStringNotContainsString('<b>exception', $output);

    }

    public function testExceptionThrownByEndEventDoesNotExecuteExceptionEvent(): void
    {

        $result = $this->runHttp('/', ['TEST_THROW_EVENT' => 'bones.end']);

        $this->assertSame('500', $result['status']);
        $this->assertStringContainsString('Thrown by bones.end', $result['output']);
        $this->assertSame('bones.end', end($result['events']));
        $this->assertNotContains('bones.exception', $result['events']);

    }

    public function testMaintenanceMode(): void
    {

        $this->writeFile($this->dir . '/storage/bones/down.json', '{"allow":["10.0.0.2"],"message":"Down message"}');

        $result = $this->runHttp('/');

        $this->assertSame('503', $result['status']);
        $this->assertStringContainsString('Down message', $result['output']);

        $this->assertSame('home', $this->runHttp('/', ['TEST_REMOTE_ADDR' => '10.0.0.2'])['output']);

        // Proxy headers are not trusted by default

        $this->assertSame('503', $this->runHttp('/', ['TEST_FORWARDED_FOR' => '10.0.0.2'])['status']);

    }

    /**
     * @dataProvider trustedProxies
     * @param array<string, string> $env
     */
    public function testMaintenanceModeTrustedProxies(string $request, array $env, bool $allowed): void
    {

        $this->writeFile($this->dir . '/storage/bones/down.json', '{"allow":["10.0.0.2"]}');
        $this->writeRequestConfig($request);

        $result = $this->runHttp('/', $env);

        $this->assertSame($allowed, $result['output'] === 'home', $result['output']);
        $this->assertSame(!$allowed, $result['status'] === '503');

    }

    /**
     * The direct connection is from 10.0.0.1, unless defined otherwise.
     *
     * @return array<string, array{string, array<string, string>, bool}>
     */
    public function trustedProxies(): array
    {

        $forwarded = ['TEST_FORWARDED_FOR' => '10.0.0.2'];

        return [
            'exact IP' => ["['trusted_proxies' => ['10.0.0.1']]", $forwarded, true],
            'CIDR range' => ["['trusted_proxies' => ['10.0.0.0/31']]", $forwarded, true],
            'client not allowed' => ["['trusted_proxies' => ['10.0.0.1']]", ['TEST_FORWARDED_FOR' => '10.0.0.3'], false],
            'spoofed address prepended by client' => ["['trusted_proxies' => ['10.0.0.1']]", ['TEST_FORWARDED_FOR' => '10.0.0.2, 10.0.0.3'], false],
            'connection not from trusted proxy' => ["['trusted_proxies' => ['10.0.0.9']]", $forwarded, false],
            'no trusted proxies' => ["['trusted_proxies' => []]", $forwarded, false],
            'null does not trust all clients' => ["['trusted_proxies' => null]", $forwarded, false],
            'custom header' => ["['trusted_proxies' => ['10.0.0.1'], 'ip_headers' => ['X-Real-IP']]", ['TEST_REAL_IP' => '10.0.0.2'], true],
            'header not listed' => ["['trusted_proxies' => ['10.0.0.1'], 'ip_headers' => ['X-Real-IP']]", $forwarded, false]
        ];

    }

    public function testTrustedProxiesFromEnvironment(): void
    {

        // Config must not be read until the environment is loaded

        $this->writeFile($this->dir . '/.env', "TRUSTED_PROXY=10.0.0.1\n");
        $this->writeFile($this->dir . '/storage/bones/down.json', '{"allow":["10.0.0.2"]}');
        $this->writeRequestConfig("['trusted_proxies' => [\\Bayfront\\Bones\\Application\\Utilities\\App::getEnv('TRUSTED_PROXY', '')]]");

        $this->assertSame('home', $this->runHttp('/', ['TEST_FORWARDED_FOR' => '10.0.0.2'])['output']);

    }

    public function testInvalidTrustedProxy(): void
    {

        $this->writeRequestConfig("['trusted_proxies' => ['invalid']]");

        $result = $this->runHttp('/');

        $this->assertSame('500', $result['status']);
        $this->assertStringContainsString('Invalid trusted proxy: invalid', $result['output']);

    }

    public function testTrustedProxiesMustBeArray(): void
    {

        $this->writeRequestConfig("['trusted_proxies' => '10.0.0.1']");

        $result = $this->runHttp('/');

        $this->assertSame('500', $result['status']);
        $this->assertStringContainsString('must be arrays', $result['output']);

    }

    /**
     * Add the request array to the app config file.
     */
    private function writeRequestConfig(string $request): void
    {

        $file = $this->dir . '/config/app.php';

        $this->writeFile($file, str_replace('return [', "return [\n    'request' => " . $request . ',', $this->readFile($file)));

    }

    public function testConfigWarningIsNotConvertedToException(): void
    {

        $this->writeFile($this->dir . '/config/app.php', '<?php echo $undefined; ' . substr($this->readFile($this->dir . '/config/app.php'), 5));

        $result = $this->runHttp('/');

        $this->assertStringContainsString('home', $result['output']);
        $this->assertNotContains('bones.exception', $result['events']);

    }

}
