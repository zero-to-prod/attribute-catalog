<?php

namespace Tests\Fixtures;

use Attribute;

#[Attribute(Attribute::TARGET_ALL | Attribute::IS_REPEATABLE)]
class Tagged
{
    public function __construct(public string $note = '') {}
}
