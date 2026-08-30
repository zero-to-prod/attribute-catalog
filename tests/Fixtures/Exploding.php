<?php

namespace Tests\Fixtures;

use Attribute;
use RuntimeException;

/**
 * Instantiating this is a failure, so a catalog that constructs nothing at scan
 * time can be proved.
 */
#[Attribute(Attribute::TARGET_CLASS)]
readonly class Exploding
{
    public function __construct()
    {
        throw new RuntimeException('Instantiated an attribute nobody asked for.');
    }
}
