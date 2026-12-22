<?php

namespace Bayfront\Bones\Tests;

use Bayfront\Bones\Application\Kernel\Console\ConsoleUtilities;
use Bayfront\Bones\Application\Utilities\Constants;
use Bayfront\Bones\BonesConstructor;
use Bayfront\Bones\Exceptions\BonesConstructorException;
use Bayfront\Bones\Exceptions\ConstantAlreadyDefinedException;
use Bayfront\Bones\Exceptions\FileAlreadyExistsException;
use Bayfront\Bones\Exceptions\UndefinedConstantException;

class UtilitiesTest extends BonesTestCase
{

    public function testConstants(): void
    {

        Constants::define('TEST', 'value');

        $this->assertTrue(Constants::isDefined('TEST'));
        $this->assertSame('value', Constants::get('TEST'));
        $this->assertSame(['TEST' => 'value'], Constants::getAll());

        Constants::remove('TEST');

        $this->assertFalse(Constants::isDefined('TEST'));

    }

    public function testDefiningExistingConstantThrowsException(): void
    {

        Constants::define('TEST', 'value');

        $this->expectException(ConstantAlreadyDefinedException::class);

        Constants::define('TEST', 'value');

    }

    public function testGettingUndefinedConstantThrowsException(): void
    {
        $this->expectException(UndefinedConstantException::class);

        Constants::get('TEST');
    }

    public function testInvalidConstructorConfigThrowsException(): void
    {
        $this->expectException(BonesConstructorException::class);

        new BonesConstructor(['base_path' => '/']);
    }

    public function testCopyAndReplaceFile(): void
    {

        $this->writeFile($this->dir . '/src.txt', 'Hello, _name_');

        ConsoleUtilities::copyFile($this->dir . '/src.txt', $this->dir . '/new/dest.txt');
        ConsoleUtilities::replaceFileContents($this->dir . '/new/dest.txt', ['_name_' => 'Bones']);

        $this->assertSame('Hello, Bones', $this->readFile($this->dir . '/new/dest.txt'));

        $this->expectException(FileAlreadyExistsException::class);

        ConsoleUtilities::copyFile($this->dir . '/src.txt', $this->dir . '/new/dest.txt');

    }

    public function testWriteFileAtomic(): void
    {

        $file = $this->dir . '/new/file.txt';

        $this->assertTrue(ConsoleUtilities::writeFileAtomic($file, 'one'));
        $this->assertTrue(ConsoleUtilities::writeFileAtomic($file, ''));
        $this->assertSame('', $this->readFile($file));
        $this->assertSame(['.', '..', 'file.txt'], scandir(dirname($file))); // No temporary files remain

        $this->assertFalse(ConsoleUtilities::writeFileAtomic($file . '/file.txt', 'one')); // Directory is a file

    }

    public function testIsValidClassName(): void
    {

        foreach (['Name', '_Name', 'Name2'] as $name) {
            $this->assertTrue(ConsoleUtilities::isValidClassName($name));
        }

        foreach (['', '2Name', '../Name', 'Name\\Space', 'Na me'] as $name) {
            $this->assertFalse(ConsoleUtilities::isValidClassName($name));
        }

    }

}
