<?php

namespace Tests\Fixtures;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class ApiSchema
{
    public function __construct(public string $name = 'api') {}
}
