<?php

namespace Bayfront\Bones\Tests;

class ConsoleTest extends BonesTestCase
{

    /**
     * @dataProvider results
     * @param array<int, string> $args
     * @param array<int, string> $events
     */
    public function testExitCodeAndEvents(array $args, int $code, array $events): void
    {

        $result = $this->runCli($args);

        $this->assertSame($code, $result['code'], $result['output']);
        $this->assertSame(array_merge(['app.bootstrap', 'app.cli'], $events), $result['events']);

    }

    /**
     * @return array<string, array{array<int, string>, int, array<int, string>}>
     */
    public function results(): array
    {
        return [
            'success' => [['example', '0'], 0, ['bones.end']],
            'failure' => [['example', '3'], 3, ['bones.end']],
            'code over 255' => [['example', '256'], 255, ['bones.end']],
            'exception' => [['example', 'exception'], 1, ['bones.exception', 'bones.end']],
            'error' => [['example', 'error'], 1, ['bones.exception', 'bones.end']],
            'unknown command' => [['unknown'], 1, ['bones.end']],
            'schedule' => [['schedule:run'], 0, ['app.schedule.start', 'app.schedule.end', 'bones.end']]
        ];
    }

    public function testMaintenanceMode(): void
    {

        $file = $this->dir . '/storage/bones/down.json';

        $result = $this->runCli(['down', '--allow=1.1.1.1, 2.2.2.2,', '--message=Message']);

        $this->assertContains('bones.down', $result['events']);
        $this->assertSame('{"allow":["1.1.1.1","2.2.2.2"],"message":"Message"}', $this->readFile($file));

        $this->assertSame(1, $this->runCli(['schedule:run'])['code']);

        $this->assertContains('bones.up', $this->runCli(['up'])['events']);
        $this->assertFileDoesNotExist($file);

    }

    /**
     * @dataProvider listCommands
     */
    public function testListCommands(string $command, string $expected): void
    {

        $result = $this->runCli([$command, '--json']);

        $this->assertSame(0, $result['code'], $result['output']);
        $this->assertJson($result['output']);
        $this->assertStringContainsString($expected, $result['output']);

        $result = $this->runCli([$command]);

        $this->assertSame(0, $result['code'], $result['output']);

    }

    /**
     * @return array<string, array{string, string}>
     */
    public function listCommands(): array
    {
        return [
            'about' => ['about:bones', '"Example":"filtered"'],
            'aliases' => ['alias:list', '"alias":"response"'],
            'cache' => ['cache:list', '[]'],
            'container' => ['container:list', '"alias":"events"'],
            'events' => ['event:list', '"event":"bones.end"'],
            'filters' => ['filter:list', '"subscription":"App\\\\Filters\\\\Example::addAbout"'],
            'routes' => ['route:list', '"destination":"Home:index"'],
            'schedule' => ['schedule:list', '[]']
        ];
    }

    public function testCache(): void
    {

        $result = $this->runCli(['cache:save']);

        $this->assertSame(0, $result['code'], $result['output']);

        $output = $this->runCli(['cache:list', '--json'])['output'];

        foreach (['Config', 'Command', 'Event', 'Filter'] as $type) {
            $this->assertStringContainsString('"type":"' . $type . '"', $output);
        }

        $this->assertSame('home', $this->runHttp('/')['output']);

        // An invalid cache uses the original files

        foreach (['config', 'commands.json', 'events.json', 'filters.json'] as $file) {
            $this->writeFile($this->dir . '/storage/bones/cache/' . $file, 'invalid');
        }

        $result = $this->runHttp('/');

        $this->assertSame('home', $result['output']);
        $this->assertContains('bones.end', $result['events']);

        $this->assertSame(0, $this->runCli(['cache:clear'])['code']);
        $this->assertSame('[]', trim($this->runCli(['cache:list', '--json'])['output']));

    }

    /**
     * @dataProvider makeCommands
     */
    public function testMakeCommands(string $command, string $file): void
    {

        $result = $this->runCli([$command, 'created']);

        $this->assertSame(0, $result['code'], $result['output']);

        $contents = $this->readFile($this->dir . '/app/' . $file);

        $this->assertStringContainsString('class Created', $contents);
        $this->assertStringContainsString('namespace App\\', $contents);

        $this->assertSame(1, $this->runCli([$command, 'created'])['code']); // Already exists
        $this->assertSame(1, $this->runCli([$command, '../created'])['code']); // Invalid name

    }

    /**
     * @return array<string, array{string, string}>
     */
    public function makeCommands(): array
    {
        return [
            'command' => ['make:command', 'Console/Commands/Created.php'],
            'controller' => ['make:controller', 'Controllers/Created.php'],
            'event' => ['make:event', 'Events/Created.php'],
            'exception' => ['make:exception', 'Exceptions/Created.php'],
            'filter' => ['make:filter', 'Filters/Created.php'],
            'model' => ['make:model', 'Models/Created.php'],
            'service' => ['make:service', 'Services/Created.php']
        ];
    }

    public function testInstallKey(): void
    {

        $this->assertSame(1, $this->runCli(['install:key'])['code']); // .env does not exist

        $this->writeFile($this->dir . '/.env', 'APP_KEY=SECURE_APP_KEY');

        $this->assertSame(0, $this->runCli(['install:key'])['code']);
        $this->assertMatchesRegularExpression('/^APP_KEY=[a-f0-9]{64}$/', $this->readFile($this->dir . '/.env'));

    }

}
