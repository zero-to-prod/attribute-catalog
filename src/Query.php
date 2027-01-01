<?php

namespace Zerotoprod\AttributeCatalog;

use Zerotoprod\AttributeCatalog\Exceptions\TagNotFoundException;

/**
 * Three depths of one index — attribute, then class, then member — narrowed by
 * lookup rather than by filtering.
 *
 * @template T of object
 * @link https://github.com/zero-to-prod/attribute-catalog
 */
final readonly class Query
{
    /**
     * @internal
     *
     * @param  list<class-string>  $names
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function __construct(
        private AttributeCatalog $Catalog,
        private array $names,
        private ?string $class = null,
        private bool $hasMember = false,
        private ?string $member = null,
        private ?Target $kind = null,
    ) {}

    /**
     * Every tagged member of one class.
     *
     * @return self<T>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function on(string $class): self
    {
        /** @var self<T> $Query */
        $Query = new self($this->Catalog, $this->names, $class, $this->hasMember, $this->member, $this->kind);

        return $Query;
    }

    /**
     * @param  string  $class  Fully Qualified Class Name
     * @param  string|null  $member  Property, case name, or null for a class-level tag
     * @return self<T>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function class(string $class, ?string $member): self
    {
        /** @var self<T> $Query */
        $Query = new self($this->Catalog, $this->names, $class, true, $member, $this->kind);

        return $Query;
    }

    /**
     * @return self<T>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function kind(Target $Target): self
    {
        /** @var self<T> $Query */
        $Query = new self($this->Catalog, $this->names, $this->class, $this->hasMember, $this->member, $Target);

        return $Query;
    }

    /**
     * @return list<Tag<T>>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function all(): array
    {
        /** @var list<Tag<T>> $tags */
        $tags = $this->Catalog->resolve($this->names, $this->class, $this->hasMember, $this->member, $this->kind);

        return $tags;
    }

    /**
     * Null when there is nothing.
     *
     * @return Tag<T>|null
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function first(): ?Tag
    {
        return $this->all()[0] ?? null;
    }

    /**
     * Throws when there is nothing.
     *
     * @return Tag<T>
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function one(): Tag
    {
        $Tag = $this->first();

        if (! $Tag instanceof Tag) {
            throw new TagNotFoundException('No tag found for: '.implode(', ', $this->names));
        }

        return $Tag;
    }
}
