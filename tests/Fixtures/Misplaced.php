<?php

namespace Tests\Fixtures;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
readonly class Misplaced {}
