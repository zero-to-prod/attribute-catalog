<?php

namespace Tests\Fixtures;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class JsonSchema extends ApiSchema {}
