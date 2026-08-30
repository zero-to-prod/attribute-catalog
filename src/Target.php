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
 */
enum Target
{
    #[Declares(flag: Attribute::TARGET_CLASS)]
    case classDeclaration;

    #[Declares(flag: Attribute::TARGET_CLASS_CONSTANT, reflector: ReflectionClassConstant::class)]
    case classConstant;

    #[Declares(flag: Attribute::TARGET_CLASS_CONSTANT, reflector: ReflectionClassConstant::class)]
    case enumCase;

    #[Declares(flag: Attribute::TARGET_PROPERTY, reflector: ReflectionProperty::class)]
    case property;

    #[Declares(flag: Attribute::TARGET_METHOD, reflector: ReflectionMethod::class)]
    case method;

    #[Declares(flag: Attribute::TARGET_PARAMETER)]
    case parameter;

    /**
     * The `Attribute::TARGET_*` flag this kind is declared with.
     *
     * @internal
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
