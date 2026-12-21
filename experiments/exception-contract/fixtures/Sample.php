<?php
namespace Demo;
use InvalidArgumentException as NativeMisuse;
use Demo\Failure\InvalidArgumentException;
throw new NativeMisuse('fixture');
throw new \RuntimeException('fixture');
throw new InvalidArgumentException('a namespaced application type');
throw MissingSetup::forProfile();
try {
    sound();
} catch (\RuntimeException $exception) {
    throw $exception;
}
