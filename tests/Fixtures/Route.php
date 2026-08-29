<?php

namespace Fixtures;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
readonly class Route
{
    public function __construct(public string $name) {}
}
