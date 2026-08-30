<?php

namespace Zerotoprod\AttributeCatalog\Internal;

use Attribute;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
readonly class Declares
{
    /**
     * @param  class-string<ReflectionClassConstant|ReflectionProperty|ReflectionMethod>|null  $reflector
     */
    public function __construct(public int $flag, public ?string $reflector = null) {}
}
