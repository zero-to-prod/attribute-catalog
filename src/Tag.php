<?php

namespace Zerotoprod\AttributeCatalog;

use ReflectionClassConstant;
use ReflectionProperty;
use Reflector;

/**
 * One attribute occurrence: the payload, the reflector that produced it, and where it was found.
 *
 * @template T of object
 * @link https://github.com/zero-to-prod/attribute-catalog
 */
final readonly class Tag
{
    /**
     * @param  T  $attribute  The payload — whatever information was put on it.
     * @param  Reflector  $target  The raw reflector, for what the payload cannot say.
     * @param  class-string  $class  The declaring class.
     * @param  string|null  $member  The declaration's name; null for a class-level tag.
     *                               For a parameter it is `"{$method}:{$parameter}"`.
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function __construct(
        public object $attribute,
        public Reflector $target,
        public Target $kind,
        public string $class,
        public ?string $member,
    ) {}

    /**
     * What the declaration holds: the case instance, the constant's value, the
     * property's default, or null.
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function value(): mixed
    {
        if ($this->target instanceof ReflectionClassConstant) {
            return $this->target->getValue();
        }

        if ($this->target instanceof ReflectionProperty) {
            return $this->target->getDefaultValue();
        }

        return null;
    }
}
