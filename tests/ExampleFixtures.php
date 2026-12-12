<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests;

/**
 * Loads a reference diagram from tests/Fixtures/Examples, shared by the
 * snapshot and round-trip tests: each file defines a builder function and the
 * Mermaid source of the same diagram.
 */
trait ExampleFixtures
{
    /**
     * @param string $name file name inside tests/Fixtures/Examples, e.g. 'state-machine.php'
     */
    protected static function loadExample(string $name): void
    {
        require_once __DIR__.'/Fixtures/Examples/'.$name;
    }
}
