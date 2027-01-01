<?php

namespace Zerotoprod\AttributeCatalog\Internal;

use Attribute;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @link https://github.com/zero-to-prod/attribute-catalog
 */
#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
readonly class Declares
{
    /**
     * @param  class-string<ReflectionClassConstant|ReflectionProperty|ReflectionMethod>|null  $reflector
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function __construct(public int $flag, public ?string $reflector = null) {}
}
