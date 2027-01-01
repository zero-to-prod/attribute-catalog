<?php

namespace Zerotoprod\AttributeCatalog;

use ArrayObject;
use Attribute;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionException;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Zerotoprod\AttributeCatalog\Exceptions\MisplacedAttributeException;
use Zerotoprod\AttributeCatalog\Exceptions\NotAnAttributeException;
use Zerotoprod\AttributeCatalog\Exceptions\UnreadableClassException;

/**
 * An immutable index of every attribute occurrence in a source.
 *
 * Locations are strings: attribute name, then declaring class, then member, then
 * target kind, holding the number of occurrences at that point. Nothing is
 * instantiated until a terminal method asks for it.
 *
 * @phpstan-type Locations array<class-string, array<class-string, array<string, array<string, int>>>>
 * @link https://github.com/zero-to-prod/attribute-catalog
 */
final readonly class AttributeCatalog
{
    /**
     * @param  Locations  $locations
     * @param  ArrayObject<string,mixed>  $memo
     */
    private function __construct(
        private array $locations,
        private ArrayObject $memo,
    ) {}

    /**
     * Visit every declaration in the source once, recording where each attribute appears.
     *
     * @throws ReflectionException
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public static function scan(Source $Source): self
    {
        $locations = [];

        foreach ($Source->classes as $class) {
            self::visit($class, $locations);
        }

        return new self(self::merge($locations, $Source->locations), new ArrayObject);
    }

    /**
     * Occurrences of exactly this attribute.
     *
     * @template T of object
     *
     * @param  class-string<T>  $attribute
     * @return Query<T>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function attribute(string $attribute): Query
    {
        $this->validate($attribute);

        /** @var Query<T> $Query */
        $Query = new Query($this, [$attribute]);

        return $Query;
    }

    /**
     * The attribute and everything extending it.
     *
     * @template T of object
     *
     * @param  class-string<T>  $attribute
     * @return Query<T>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function instancesOf(string $attribute): Query
    {
        /** @var Query<T> $Query */
        $Query = new Query($this, $this->family($attribute));

        return $Query;
    }

    /**
     * Write this catalog's locations to a file readable by `Source::compiled()`.
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function compile(string $path): void
    {
        file_put_contents($path, '<?php return '.var_export($this->locations, true).';'.PHP_EOL);
    }

    /**
     * @internal
     *
     * @param  Locations  $a
     * @param  Locations  $b
     * @return Locations
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public static function merge(array $a, array $b): array
    {
        foreach ($b as $attribute => $classes) {
            foreach ($classes as $class => $members) {
                foreach ($members as $member => $kinds) {
                    foreach ($kinds as $kind => $count) {
                        $a[$attribute][$class][$member][$kind] = $count;
                    }
                }
            }
        }

        return $a;
    }

    /**
     * Instantiate and return the tags a narrowed query addresses, in source then declaration order.
     *
     * @internal
     *
     * @param  list<class-string>  $names
     * @return list<Tag<object>>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function resolve(array $names, ?string $class, bool $hasMember, ?string $member, ?Target $kind): array
    {
        $tags = [];

        foreach ($this->classesOf($names, $class) as $currentClass) {
            foreach ($this->membersOf($names, $currentClass, $hasMember, $member) as $currentMember) {
                foreach ($names as $name) {
                    foreach (Target::cases() as $Target) {
                        if ($kind instanceof Target && $kind !== $Target) {
                            continue;
                        }

                        $count = $this->locations[$name][$currentClass][$currentMember][$Target->name] ?? 0;

                        for ($index = 0; $index < $count; $index++) {
                            $tags[] = $this->tag($name, $currentClass, $currentMember, $Target, $index);
                        }
                    }
                }
            }
        }

        return $tags;
    }

    /**
     * The attribute and every recorded attribute extending it, validated once.
     *
     * @param  class-string  $attribute
     * @return list<class-string>
     */
    private function family(string $attribute): array
    {
        $key = "family:$attribute";
        $family = $this->memo[$key] ?? null;

        if (is_array($family)) {
            /** @var list<class-string> $family */
            return $family;
        }

        $this->validate($attribute);
        $family = [$attribute];

        foreach (array_keys($this->locations) as $name) {
            if ($name !== $attribute && is_subclass_of($name, $attribute)) {
                $this->validate($name);
                $family[] = $name;
            }
        }

        $this->memo[$key] = $family;

        return $family;
    }

    /**
     * Load the attribute class, read its `#[Attribute]` flags, and check every
     * recorded occurrence against them. Memoized per family.
     *
     * @param  class-string  $attribute
     */
    private function validate(string $attribute): void
    {
        if (($this->memo["validated:$attribute"] ?? null) === true) {
            return;
        }

        if (! class_exists($attribute)) {
            throw new NotAnAttributeException("Attribute class cannot be loaded: $attribute");
        }

        $ReflectionAttributes = new ReflectionClass($attribute)->getAttributes(Attribute::class);

        if ($ReflectionAttributes === []) {
            throw new NotAnAttributeException("Class carries no #[Attribute]: $attribute");
        }

        $flags = $ReflectionAttributes[0]->newInstance()->flags;

        foreach ($this->locations[$attribute] ?? [] as $class => $members) {
            foreach ($members as $member => $kinds) {
                foreach (Target::cases() as $Target) {
                    if (! isset($kinds[$Target->name]) || ($flags & $Target->flag()) !== 0) {
                        continue;
                    }

                    throw new MisplacedAttributeException(
                        "Attribute $attribute is not allowed on $Target->name $class".($member === '' ? '' : "::$member")
                    );
                }
            }
        }

        $this->memo["validated:$attribute"] = true;
    }

    /**
     * @param  list<class-string>  $names
     * @return list<class-string>
     */
    private function classesOf(array $names, ?string $class): array
    {
        if ($class !== null) {
            /** @var class-string $class */
            return [$class];
        }

        $classes = [];

        foreach ($names as $name) {
            foreach (array_keys($this->locations[$name] ?? []) as $found) {
                $classes[$found] = true;
            }
        }

        return array_keys($classes);
    }

    /**
     * @param  list<class-string>  $names
     * @param  class-string  $class
     * @return list<string>
     */
    private function membersOf(array $names, string $class, bool $hasMember, ?string $member): array
    {
        if ($hasMember) {
            return [$member ?? ''];
        }

        $members = [];

        foreach ($names as $name) {
            foreach (array_keys($this->locations[$name][$class] ?? []) as $found) {
                $members[$found] = true;
            }
        }

        return array_keys($members);
    }

    /**
     * @param  class-string  $name
     * @param  class-string  $class
     * @return Tag<object>
     */
    private function tag(string $name, string $class, string $member, Target $Target, int $index): Tag
    {
        $key = "tag:$name|$class|$Target->name|$member|$index";
        $Tag = $this->memo[$key] ?? null;

        if ($Tag instanceof Tag) {
            return $Tag;
        }

        $Reflector = self::reflector($class, $Target, $member);
        $ReflectionAttributes = $Reflector->getAttributes($name);

        $Tag = new Tag(
            $ReflectionAttributes[$index]->newInstance(),
            $Reflector,
            $Target,
            $class,
            $member === '' ? null : $member,
        );

        $this->memo[$key] = $Tag;

        return $Tag;
    }

    /**
     * @param  class-string  $class
     * @return ReflectionClass<object>|ReflectionClassConstant|ReflectionProperty|ReflectionMethod|ReflectionParameter
     */
    private static function reflector(string $class, Target $Target, string $member): ReflectionClass|ReflectionClassConstant|ReflectionProperty|ReflectionMethod|ReflectionParameter
    {
        try {
            if ($Target === Target::parameter) {
                [$method, $parameter] = explode(':', $member, 2);

                return new ReflectionParameter([$class, $method], $parameter);
            }

            $Reflector = $Target->reflector();

            if ($Reflector === null) {
                return new ReflectionClass($class);
            }

            return new $Reflector($class, $member);
        } catch (ReflectionException $ReflectionException) {
            throw new UnreadableClassException("Cannot reflect $Target->name $class::$member", 0, $ReflectionException);
        }
    }

    /**
     * @param  class-string  $class
     * @param  Locations  $locations
     *
     * @throws ReflectionException
     */
    private static function visit(string $class, array &$locations): void
    {
        // One autoload attempt: every check after this one is declared-only, so a
        // file that declares something other than the name its path implies is
        // included once rather than once per check.
        $exists = class_exists($class) || interface_exists($class, false);

        // A trait's tagged members surface once per using class, which is where
        // getDeclaringClass() puts them, so the trait itself is never a source.
        if (trait_exists($class, false)) {
            return;
        }

        if (! $exists) {
            throw new UnreadableClassException("Cannot reflect class: $class");
        }

        $ReflectionClass = new ReflectionClass($class);

        self::record($ReflectionClass->getAttributes(), $locations, $ReflectionClass->getName(), Target::classDeclaration, null);

        foreach ($ReflectionClass->getReflectionConstants() as $ReflectionClassConstant) {
            if ($ReflectionClassConstant->getDeclaringClass()->getName() !== $class) {
                continue;
            }

            self::record(
                $ReflectionClassConstant->getAttributes(),
                $locations,
                $class,
                $ReflectionClassConstant->isEnumCase() ? Target::enumCase : Target::classConstant,
                $ReflectionClassConstant->getName(),
            );
        }

        foreach ($ReflectionClass->getProperties() as $ReflectionProperty) {
            if ($ReflectionProperty->getDeclaringClass()->getName() !== $class) {
                continue;
            }

            self::record(
                $ReflectionProperty->getAttributes(),
                $locations,
                $class,
                Target::property,
                $ReflectionProperty->getName(),
            );
        }

        foreach ($ReflectionClass->getMethods() as $ReflectionMethod) {
            if ($ReflectionMethod->getDeclaringClass()->getName() !== $class) {
                continue;
            }

            self::record($ReflectionMethod->getAttributes(), $locations, $class, Target::method, $ReflectionMethod->getName());

            foreach ($ReflectionMethod->getParameters() as $ReflectionParameter) {
                self::record(
                    $ReflectionParameter->getAttributes(),
                    $locations,
                    $class,
                    Target::parameter,
                    $ReflectionMethod->getName().':'.$ReflectionParameter->getName(),
                );
            }
        }
    }

    /**
     * Record one location per attribute name found, keyed so a revisit overwrites
     * rather than appends.
     *
     * @param  list<ReflectionAttribute<object>>  $ReflectionAttributes
     * @param  Locations  $locations
     * @param  class-string  $class
     */
    private static function record(array $ReflectionAttributes, array &$locations, string $class, Target $Target, ?string $member): void
    {
        if ($ReflectionAttributes === []) {
            return;
        }

        $counts = [];

        foreach ($ReflectionAttributes as $ReflectionAttribute) {
            $name = $ReflectionAttribute->getName();
            $counts[$name] = ($counts[$name] ?? 0) + 1;
        }

        foreach ($counts as $name => $count) {
            $locations[$name][$class][$member ?? ''][$Target->name] = $count;
        }
    }
}
