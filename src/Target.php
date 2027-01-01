<?php

namespace Zerotoprod\AttributeCatalog;

use Attribute;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionProperty;
use Zerotoprod\AttributeCatalog\Internal\Declares;

/**
 * The kind of declaration an attribute occurrence was found on.
 *
 * `classDeclaration`, not `class`: PHP reserves that constant name for class-name
 * fetching, and an enum case called `class` is a fatal error.
 *
 * Each case carries its own facts. Reading them back is the same move the package
 * exists to offer, done here with plain reflection rather than a `Catalog`, since
 * placement validation is what would ask.
 * @link https://github.com/zero-to-prod/attribute-catalog
 */
enum Target
{
    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    #[Declares(flag: Attribute::TARGET_CLASS)]
    case classDeclaration;

    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    #[Declares(flag: Attribute::TARGET_CLASS_CONSTANT, reflector: ReflectionClassConstant::class)]
    case classConstant;

    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    #[Declares(flag: Attribute::TARGET_CLASS_CONSTANT, reflector: ReflectionClassConstant::class)]
    case enumCase;

    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    #[Declares(flag: Attribute::TARGET_PROPERTY, reflector: ReflectionProperty::class)]
    case property;

    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    #[Declares(flag: Attribute::TARGET_METHOD, reflector: ReflectionMethod::class)]
    case method;

    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    #[Declares(flag: Attribute::TARGET_PARAMETER)]
    case parameter;

    /**
     * The `Attribute::TARGET_*` flag this kind is declared with.
     *
     * @internal
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function flag(): int
    {
        return self::declared()[$this->name]->flag;
    }

    /**
     * The reflector addressed by `(class, member)`, or null for a kind PHP
     * addresses differently.
     *
     * @internal
     *
     * @return class-string<ReflectionClassConstant|ReflectionProperty|ReflectionMethod>|null
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function reflector(): ?string
    {
        return self::declared()[$this->name]->reflector;
    }

    /**
     * Read once per process; the cases cannot change under it.
     *
     * @return array<string, Declares>
     */
    private static function declared(): array
    {
        /** @var array<string, Declares> $declared */
        static $declared = [];

        if ($declared === []) {
            foreach (new ReflectionEnum(self::class)->getCases() as $Case) {
                foreach ($Case->getAttributes(Declares::class) as $ReflectionAttribute) {
                    $declared[$Case->getName()] = $ReflectionAttribute->newInstance();
                }
            }
        }

        return $declared;
    }
}
