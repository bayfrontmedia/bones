<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Bones;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Bones\Exceptions\BonesConstructorException;
use Bayfront\Bones\Interfaces\BonesConstructorInterface;

class BonesConstructor implements BonesConstructorInterface
{

    /** @var array<mixed> */
    protected array $config;

    /**
     * @param array<mixed> $config
     * @throws BonesConstructorException
     */
    public function __construct(array $config)
    {

        if (Arr::isMissing($config, [
                'base_path',
                'public_path'
            ]) || !is_string($config['base_path'])
            || !is_string($config['public_path'])) {

            throw new BonesConstructorException('Unable to create class (' . __CLASS__ . '): Invalid config array');

        }

        $this->config = $config;

    }

    /**
     * @inheritDoc
     */
    public function getBasePath(): string
    {
        /** @var string $path */
        $path = $this->config['base_path'];

        return $path;
    }

    /**
     * @inheritDoc
     */
    public function getPublicPath(): string
    {
        /** @var string $path */
        $path = $this->config['public_path'];

        return $path;
    }
}