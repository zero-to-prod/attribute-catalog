# zero-to-prod/attribute-catalog — design spec

Tag anything PHP lets you tag — a class, a constant, an enum case, a property, a
method, a parameter — with an ordinary class, put information on that class, and
pull every occurrence back out by its fully qualified name.

The catalog knows nothing about what any attribute means. It knows where
attributes are and what they carry.

This document is the whole of what is needed to build the package: identity,
invariants, public surface, scan algorithm, and the order to build it in.

## Package

| | |
|---|---|
| Name | `zero-to-prod/attribute-catalog` |
| Namespace | `ZeroToProd\AttributeCatalog` |
| PHP | `^8.2` |
| Runtime dependencies | none |
| First release | `0.1.0`, stabilising to `1.0.0` when a second consumer has migrated |

No runtime dependency on `composer/composer`: the classmap source reads the
`Composer\Autoload\ClassLoader` already registered in `spl_autoload_functions()`,
a class every composer project has in `vendor/`.

```json
{
    "name": "zero-to-prod/attribute-catalog",
    "description": "Find every PHP attribute in a codebase and query it by fully qualified name.",
    "keywords": ["php", "attributes", "reflection", "metadata", "catalog"],
    "license": "MIT",
    "require": {
        "php": "^8.2"
    },
    "require-dev": {
        "laravel/pint": "^1.0",
        "phpstan/phpstan": "^2.0",
        "phpunit/phpunit": "^11.0"
    },
    "autoload": {
        "psr-4": {"ZeroToProd\\AttributeCatalog\\": "src/"}
    },
    "autoload-dev": {
        "psr-4": {"ZeroToProd\\AttributeCatalog\\Tests\\": "tests/"}
    },
    "scripts": {
        "fix": "pint",
        "analyse": "phpstan analyse --level=max",
        "test": "phpunit"
    },
    "config": {"sort-packages": true},
    "minimum-stability": "stable"
}
```

```
src/
    Catalog.php          Query.php        Tag.php
    Source.php           Target.php
    Exceptions/
        CatalogException.php          MisplacedAttributeException.php
        NotAnAttributeException.php   TagNotFoundException.php
        UnreadableClassException.php
tests/
    Fixtures/            one tagged class per target kind, plus a misplaced one
    CatalogTest.php      one test per invariant, named for it
```

### Language floor

**PHP 8.2**, and every version-bound feature is load-bearing except one.

| Feature | Needed by | Since |
|---|---|---|
| Attributes, `ReflectionAttribute::IS_INSTANCEOF`, promotion | the whole idea, `instancesOf()` | 8.0 |
| Enums, attributes on enum cases, `ReflectionClassConstant::isEnumCase()` | `Target`, `Tag::value()`, and most of what anyone tags | 8.1 |
| `readonly class` | `Tag`, `Source`, `AttributeCatalog`, `Query` | 8.2 |

Only the last is cosmetic: `final class` with promoted `public readonly`
properties drops the floor to **8.1** and changes nothing else. Below 8.1 the
package stops being itself — enum-case tagging is most of what it exists to serve.

Nothing requires 8.3, 8.4 or 8.5. An attribute's *arguments* are PHP's problem,
not the catalog's: closures in attribute arguments need 8.5, and a consumer on an
older runtime writes a static callable instead. The catalog is unaffected.

## Invariants

These hold for every query, and each one is a test.

1. **An attribute is an ordinary class.** No interface to implement, no base class,
   no naming convention, no registration. `#[Attribute]` is the only requirement,
   and it is PHP's, not the catalog's.
2. **Provenance is invisible.** An attribute declared in a vendor package is
   catalogued exactly as one declared in application code.
3. **A tag is one attribute occurrence, not one target.** A repeatable attribute
   used twice on the same property yields two tags carrying two payloads.
4. **A tag carries both sides.** The payload instance and the reflector travel
   together with the location that produced them. Neither is re-derived at the
   call site.
5. **The attribute's fully qualified name is the primary key.** Every query starts
   from it; nothing else identifies a family.
6. **Narrowing never rescans.** `of()`, `on(class)` and `for(class, member)` are
   three depths of one index — attribute, then class, then member — so addressing
   a single declaration costs a lookup, not a filter over a list.
7. **Cardinality is chosen by the caller.** `all()` returns a list, `first()`
   returns null when there is nothing, `one()` throws. The difference is
   load-bearing: an enum case missing its metadata is a bug, a property without an
   optional tag is not.
8. **Matching is exact unless asked otherwise.** `of()` matches the attribute
   named. `instancesOf()` matches it and its subclasses. An attribute hierarchy is
   never folded together by default.
9. **Placement is validated.** PHP defers the `#[Attribute]` flags check to
   `newInstance()`, and so never performs it for a target nobody instantiates. The
   catalog compares every recorded occurrence against the declared flags the first
   time that family is touched, and throws.
10. **Scanning is one pass.** Every declaration is visited once and its attribute
    names recorded. A query never rescans, and adding a query costs nothing at
    scan time.
11. **Declarations are deduped by declaring class, kind and member.** An attribute
    on an inherited or trait method is one tag per declaring class, not one per
    class that reflects it.
12. **Order is source order, then declaration order.** The catalog applies no sort
    and offers none: what an order means belongs to whoever wrote the attribute.
13. **Payloads are instantiated on query and memoized.** Scanning records
    locations — strings. Nothing is constructed for an attribute nobody asked for,
    and nothing is constructed twice.
14. **The catalog knows only what is tagged.** It cannot enumerate the members a
    class declares, so it answers no question about absence. Negation and
    untagged-inclusive walks stay where the universe is known.
15. **A source is a set of classes, however that set was computed.** A classmap, a
    literal list, or a compiled file are the same input. The catalog does not
    route, discover on its own behalf, or reach for a framework.
16. **A catalog is immutable.** Scanning produces one; there is no register, add or
    forget. Two queries against the same catalog answer identically.

## Core API

Five public types and five exceptions. Userland holds `AttributeCatalog`, receives `Tag`,
and names `Target` only when filtering by kind.

### Target

```php
enum Target
{
    case classDeclaration;
    case classConstant;
    case enumCase;
    case property;
    case method;
    case parameter;
}
```

`classDeclaration`, not `class`: PHP reserves that constant name for class-name
fetching, and an enum case called `class` is a fatal error, not a style choice.

| Reflector | `Target` |
|---|---|
| `ReflectionClass`, `ReflectionEnum` | `classDeclaration` |
| `ReflectionClassConstant` where `isEnumCase()` | `enumCase` |
| `ReflectionClassConstant` otherwise | `classConstant` |
| `ReflectionProperty` | `property` |
| `ReflectionMethod` | `method` |
| `ReflectionParameter` | `parameter` |

### Tag

```php
/** @template T of object */
final readonly class Tag
{
    public function __construct(
        /** @var T */
        public object $attribute,   // the payload — whatever information was put on it
        public Reflector $target,   // the raw reflector, for what the payload cannot say
        public Target $kind,
        public string $class,       // declaring class
        public ?string $member,     // see below; null for a class-level tag
    ) {}

    public function value(): mixed;
}
```

`member` is the declaration's name: the constant or case name, the property name,
the method name. It is `null` for `classDeclaration`. For `parameter` it is
`"{$method}:{$parameter}"`, which keeps invariant 11's dedupe key unique when two
parameters of one method are both tagged.

`value()` resolves what the declaration holds, so a caller rarely touches the
reflector:

| Kind | `value()` |
|---|---|
| `enumCase` | the case instance — `->value` for a backed enum |
| `classConstant` | the constant's value |
| `property` | its default value, or null |
| everything else | null |

### Source

```php
final readonly class Source
{
    /** Every class under a namespace prefix, via the registered composer autoloader. */
    public static function classmap(string $prefix): self;

    /** @param list<class-string> $classes */
    public static function classes(array $classes): self;

    /** Locations written by Catalog::compile(). */
    public static function compiled(string $path): self;

    public function with(self $Source): self;
}
```

### Catalog

```php
final readonly class Catalog
{
    public static function scan(Source $Source): self;

    /**
     * @template T of object
     * @param class-string<T> $attribute
     * @return Query<T>
     */
    public function of(string $attribute): Query;

    /**
     * The attribute and everything extending it.
     *
     * @template T of object
     * @param class-string<T> $attribute
     * @return Query<T>
     */
    public function instancesOf(string $attribute): Query;

    /** Write this catalog's locations to a file readable by Source::compiled(). */
    public function compile(string $path): void;
}
```

### Query

```php
/** @template T of object */
final readonly class Query
{
    /** @return self<T> */
    public function on(string $class): self;

    /** @return self<T> */
    public function for(string $class, ?string $member): self;

    /** @return self<T> */
    public function kind(Target $Target): self;

    /** @return list<Tag<T>> */
    public function all(): array;

    /** @return Tag<T>|null */
    public function first(): ?Tag;

    /** @return Tag<T> */
    public function one(): Tag;
}
```

`of()` and `instancesOf()` are generic, so a payload is typed at the call site
without a docblock there — the property that lets a catalog replace a hand-written
reader without losing ground under phpstan at max. `for` is a legal method name:
reserved words have been permitted since PHP 7.0.

Terminals are named for cardinality — `all`, `first`, `one` — not for content.
`get()` would say nothing about whether absence returns null or throws, and
invariant 7 makes that the distinction that matters.

### Exceptions

All extend `CatalogException extends RuntimeException`, so one catch handles the
package.

| Exception | Thrown when | Invariant |
|---|---|---|
| `NotAnAttributeException` | a queried class carries no `#[Attribute]` | 1, 5 |
| `MisplacedAttributeException` | an occurrence's target kind is not in the attribute's declared flags | 9 |
| `TagNotFoundException` | `one()` finds nothing | 7 |
| `UnreadableClassException` | a source names a class that cannot be autoloaded or reflected | 15 |

## How it works

### Resolving a source

`Source::classes()` passes its list through. `Source::compiled()` reads a file of
locations and skips scanning entirely. `Source::classmap($prefix)` resolves classes
in two steps, because composer's classmap is only complete under an optimised
autoloader:

1. Find the `Composer\Autoload\ClassLoader` among `spl_autoload_functions()`.
2. Take `getClassMap()`, filtered by prefix. Then, for each PSR-4 prefix in
   `getPrefixesPsr4()` that overlaps, walk its directories and derive a class name
   per `.php` file from its path.

Union the two, sort for determinism, and hand the list on. A file that does not
declare the class its path implies is skipped; a class that fails to load throws
`UnreadableClassException`.

### One pass

For each class in the source, in source order: reflect it, then visit the class
itself, its constants and cases, its properties, its methods, and its methods'
parameters — in declaration order. At each declaration call `getAttributes()`
once and record, per attribute name found, a location of `(class, kind, member)`.
Nothing is instantiated and no attribute class is loaded.

Locations are stored in a three-level array — attribute name, then class, then
member — which is invariant 6 made literal: `for()` is two array reads.

Dedupe on write, keyed by the declaring class rather than the reflected one, so an
inherited method contributes once (invariant 11). Traits are not scanned as
sources; a trait's tagged members surface once per using class, which is where
`getDeclaringClass()` puts them.

### First touch of a family

On the first query for an attribute, load the attribute class, read its
`#[Attribute]` flags, and check every recorded location's kind against them —
throwing `MisplacedAttributeException` on the first violation, and
`NotAnAttributeException` if the class carries no `#[Attribute]` at all. Memoize
the verdict; later queries for the same family skip it.

`instancesOf()` additionally resolves which recorded attribute names are subclasses
of the one named, once per family, and merges their locations in source order.

### Instantiating

A terminal method instantiates only the locations it is about to return, by
reflecting that one declaration and calling `newInstance()` on the matching
`ReflectionAttribute`. Instances are memoized per location, so a point lookup on a
render path pays reflection once per process (invariant 13).

### Compiling

`compile()` writes the location array — strings only — to a PHP file via
`var_export`. `Source::compiled()` reads it back and constructs a catalog that has
never reflected anything. This is what makes the package viable in a
request-per-process runtime: scanning a few hundred classes costs tens of
milliseconds, and a compiled catalog costs one `include`.

Placement validation still runs on first touch, so a compiled catalog is not a way
to skip invariant 9 — only a way to skip the walk.

## Using it

### Define

An attribute is a class. Give it whatever information the consumer needs.

```php
#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
readonly class AdminLink
{
    public function __construct(public ?int $order = null) {}
}

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY)]
readonly class Audited
{
    public function __construct(public string $reason) {}
}
```

### Tag

Anywhere the flags allow, in any class the catalog's source reaches.

```php
enum Web: string
{
    #[AdminLink(order: 2)]
    case llms = '/llms.txt';

    #[Audited(reason: 'writes the sitemap')]
    public static function rebuild(): void {}
}
```

### Build one

Framework-free, and scanned once per process:

```php
$Catalog = Catalog::scan(Source::classmap('App\\'));
```

In Laravel, a singleton, reading a compiled file when one has been written:

```php
$this->app->singleton(Catalog::class, static fn (): Catalog => Catalog::scan(
    file_exists($path = base_path('bootstrap/cache/attributes.php'))
        ? Source::compiled($path)
        : Source::classmap('App\\'),
));
```

A test that needs a fixture outside the application scans a literal list:

```php
$Catalog = Catalog::scan(Source::classes([TaggedFixture::class]));
```

### Read

**Point lookup** — class and member both known, metadata required:

```php
$Catalog->of(ThemeLabel::class)->for(Theme::class, $Case->name)->one()->attribute->label;
```

Optional metadata reads the same way and answers null:

```php
$Tag = $Catalog->of(TextInput::class)->for($class, $property)->first();

return [...$Tag?->attribute->attributes ?? []];
```

**Every tagged member of one class**, in declaration order:

```php
foreach ($Catalog->of(Request::class)->on($class)->all() as $Tag) {
    yield $Tag->member => $Tag->attribute;
}
```

**Every occurrence anywhere**, with the sort belonging to the consumer:

```php
$links = $Catalog->of(AdminLink::class)->kind(Target::enumCase)->all();

usort($links, static fn (Tag $A, Tag $B): int
    => ($A->attribute->order ?? PHP_INT_MAX) <=> ($B->attribute->order ?? PHP_INT_MAX));

foreach ($links as $Tag) {
    $Tag->member;             // 'llms'
    $Tag->value()->value;     // '/llms.txt'
}
```

**Presence filter** — the catalog supplies the tagged members, the class supplies
the universe:

```php
$excluded = array_column($Catalog->of(ExcludeFromSitemap::class)->on(Web::class)->all(), 'member');

return array_values(array_filter(Web::cases(), static fn (Web $Case): bool
    => ! in_array($Case->name, $excluded, true)));
```

**Subclass sweep** — one query for a whole attribute hierarchy:

```php
foreach ($Catalog->instancesOf(ApiSchema::class)->all() as $Tag) {
    $schema = $Tag->attribute->resolve();
}
```

**Class-level lookup** — a tag with no member:

```php
$Catalog->of(Table::class)->for($class, null)->first()?->attribute->name;
```

## Why this over other patterns

Ranked by what a codebase gains over the pattern it would otherwise reach for.
Every one of these is a case where the alternative works — the argument is about
which failure it makes possible. The examples are drawn from the reference
consumer described below; none of them ships in the package.

### 1. Sparse opt-out over a large, uniform set

`ExcludeFromSitemap` tags 21 of the route cases. The alternative is a list of
excluded paths in config.

```php
// config/sitemap.php
'exclude' => ['/llms.txt', '/admin/links', '/register'],
```

Rename `/register` to `/signup` and the exclusion silently stops matching. Nothing
fails: the page is simply sitemapped, `CrawlerTest` fetches it, it returns 200, and
the suite stays green while a page nobody meant to publish is published. The list
is keyed by a string that the thing it describes is free to change.

```php
#[ExcludeFromSitemap]
case register = '/signup';
```

Attached to the declaration, the exclusion moves with the rename because it is part
of it. The second gain is typing: `Config::array('sitemap.exclude')` is `mixed`
until it is narrowed, and phpstan at max makes that the caller's problem every
time. `$Tag->attribute` is the attribute's own type.

### 2. Several independent facts about the same case

`Theme` carries four: label, description, color, icon. As `match` expressions —
which this project forbids for exactly this reason — that is four methods, each
naming every case.

```php
public function label(): string
{
    return match ($this) { self::light => 'Light', self::dark => 'Dark', self::system => 'System' };
}
// …and description(), color(), icon(), each repeating the case list
```

Adding a fifth theme is four edits in four places, and the fourth is the one you
forget. Tagged, every fact about a case is in one block, and adding a case is one
edit:

```php
#[ThemeLabel('Nord')]
#[ThemeDescription('Cool blues')]
#[ThemeColor('#5e81ac')]
#[ThemeIcon(SvgName::moon)]
case nord = 'nord';
```

The trade is real and worth stating: `match` is exhaustiveness-checked by phpstan
at compile time, while a missing attribute is caught by `one()` at the moment it is
read. You are exchanging a static check for locality. At one dimension `match`
wins; at four it stops being maintainable, which is where this project is.

### 3. Architectural rules become assertions

This is the case that is not a replacement — it is a capability nothing here has.

The project currently states its boundary rules as three custom `AbstractRector`
classes: a registry must name every plugin, a namespace must not name another, a
package must not reflect. Each is a rule class, a fixture, and a config block. With
a catalog, a rule about *tagged declarations* is a line in a test:

```php
test('every admin route is either linked or deliberately hidden', function (): void {
    $tagged = [
        ...array_column($Catalog->of(AdminLink::class)->on(Admin::class)->all(), 'member'),
        ...array_column($Catalog->of(ExcludeFromSitemap::class)->on(Admin::class)->all(), 'member'),
    ];

    expect(array_column(Admin::cases(), 'name'))->each->toBeIn($tagged);
});
```

```php
test('no two admin links claim the same position', function (): void {
    $orders = array_filter(array_map(
        static fn (Tag $Tag): ?int => $Tag->attribute->order,
        $Catalog->of(AdminLink::class)->all(),
    ));

    expect($orders)->toBe(array_unique($orders));
});
```

Neither is expressible as a rector rule without writing one, and both are the kind
of invariant that otherwise survives only as a paragraph in a document.

### 4. One list assembled from sources that share nothing

`AdminLink` spans `Web`, `Admin` and `ApiRoute` — three enums with no common
interface and no reason to acquire one. The alternative is what this project built:
a registry of indexes, a registry of plugins, a host that sweeps them, and a rector
rule to catch the plugin somebody wrote and never registered.

```php
enum PluginIndex: string
{
    case adminLink = AdminLink::class;   // the second edit, and the forgettable one
}
```

Registration exists only because collection needs a list of places to look. When
the source is a classmap, the declaration *is* the registration, the second edit
disappears, and so does the rule that existed to catch its absence. A new tagged
case in a fourth enum needs no edit anywhere else.

### 5. Extension across a package boundary

A package that ships a consumer cannot name the classes an application will tag.
Laravel's usual answer is a config manifest of class names, which works and costs a
file, an ordering question, and a `mixed` to narrow. A catalog needs neither: the
package queries by its own attribute's name, and the application's only act is
tagging.

```php
// in the package
foreach ($Catalog->of(Auditable::class)->all() as $Tag) { /* … */ }

// in the application — the whole of the integration
#[Auditable(reason: 'PII')]
public string $email;
```

This is the property that makes `app/Plugins` shippable, and the reason its
`DescribesPlugin` contract can be deleted rather than published: an attribute class
is a smaller, more stable public surface than an interface.

### 6. Metadata that has to compute something

The usual objection to attributes is that arguments must be constant expressions.
On PHP 8.5 a closure is one, and this project already relies on it:

```php
#[Request([Request::rules => static function () {
    return [...Users::email->rules(), Rule::email, Rule::unique('users')];
}])]
public string $email;
```

The rules stay on the property they validate while still reading the column enum at
call time. The alternative — a `rules()` method per DTO returning an array keyed by
property name — splits the declaration from the thing declared and reintroduces the
string key from case 1.

### Where another pattern still wins

- **Per-instance hydration.** `Describe` and `Column` are read while an object is
  being constructed, against values only that instance has. A catalog of
  declarations has nothing to offer there.
- **Exhaustiveness.** One fact per case, checked at compile time, is a `match`.
  Reach for the catalog when the facts multiply, not before.
- **Values that vary by environment.** An attribute is fixed at deploy. A URL that
  differs between staging and production is config, and stays config.
- **Swapping one implementation for another.** Container binding already does that
  in one line; a catalog would be a lookup in search of a choice.

## Non-goals

- **Per-instance hydration.** Packages like `zero-to-prod/data-model` and
  `db-model` read their own attributes while constructing an object, against
  values only that instance has. A catalog of declarations has nothing to offer
  there, and should not try.
- **The untagged universe.** By invariant 14 the catalog supplies the attribute on
  a property, never the list of properties. A consumer that must walk everything
  and read a tag where one exists keeps its walk and uses `for()->first()`.
- **Negation.** A `missing()` query would require knowing the complete set a class
  declares, which invariant 14 denies on purpose.
- **Ordering, grouping, rendering.** Each would put the catalog back in the
  business of knowing what an attribute means.
- **Multi-attribute queries.** `of()` per family reads better than a keyed bundle,
  and nothing has wanted two families in one call.
- **Static, non-loading reflection.** Worth it only against a whole vendor tree.
  A prefix-scoped scan of application code does not need it.
- **Writing or generating attributes.** The catalog reads.
- **A framework bridge.** The singleton, the compile command and the config live in
  `zero-to-prod/laravel-attribute-catalog`, matching the split this namespace
  already keeps between `laravel-openapi` and its core.

## Reference consumer

The surface above was sized against one application, where 23 attribute classes
are read by nine hand-written reflection sites in six shapes. None of this ships
in the package; it is the evidence that the six shapes are covered.

| Shape | Reader it replaces | Query |
|---|---|---|
| Point lookup on a known member | a trait doing `ReflectionEnumUnitCase` per call, 18 call sites | `for()->one()` |
| Optional point lookup | a trait reading one property's attribute | `for()->first()` |
| Every tagged property of self | request and response DTO schema builders | `on()->all()` |
| Presence filter within one class | an enum filtering its own cases | `on()->all()`, diffed by the caller |
| Sweep across unrelated classes | a registry, a host and a rector rule enforcing the registry | `of()->all()` |
| Subclass sweep over controllers | a walk of the router matching `IS_INSTANCEOF` | `instancesOf()->all()` |
| Class-level, vendor-declared | a trait reading `#[Table]` off `static::class` | `for($class, null)->first()` |

Two findings from that consumer are worth carrying into the package's tests:

- The point-lookup shape is on a render path. Invariant 6 exists because a catalog
  that answers it by filtering a list would be slower than the direct reflection it
  replaces, and the compiled source exists because a per-request scan would be too.
- Adopting the catalog let three custom rector rules be deleted — a registry-
  completeness rule, a namespace-dependency rule and a reflection-monopoly rule.
  All three existed to protect a registry that discovery removes. That is the
  package's strongest argument, and it belongs in the README.

## Build order

Each step ends with the tests for the invariants it introduces.

1. `Target`, `Tag`, `Source::classes()`, and a scanner over an explicit list —
   visiting every target kind, recording locations. Invariants 3, 4, 10, 11, 12.
2. `Catalog::of()` and `Query` with `all`/`first`/`one`, `on`, `for`, `kind`.
   Invariants 5, 6, 7, 13, 16.
3. Placement validation and the exceptions. Invariants 1, 9.
4. `instancesOf()`. Invariant 8.
5. `Source::classmap()`. Invariants 2, 15.
6. `compile()` and `Source::compiled()`. Performance, and invariant 9 must still
   hold against a compiled catalog.

Fixtures carry one tagged declaration per target kind, one repeatable attribute
used twice on a single target, one attribute on an inherited method, one on a
trait method, and one deliberately misplaced — the last expected to throw rather
than to be catalogued.

## Distribution

- **Versioning.** `0.x` until a second consumer has migrated; the interface most
  likely to move is `Source`, since a new kind of source is the obvious extension.
- **Static analysis.** phpstan at max, with the generic templates on `of()`,
  `instancesOf()`, `Query` and `Tag` carried in docblocks. No phpstan extension is
  needed and none should be shipped.
- **MCP server.** This namespace documents its packages to coding agents rather
  than only to people, as `db-model`, `schema-validator`, `laravel-rector` and
  `laravel-openapi` each do. Ship the same three tools: `readme` for installation
  and usage, `ThemeLabel` for exact signatures with everything unlisted declared
  internal, and `install` for writing the binding and the compile step into a host
  application.
- **README.** Lead with the pattern comparison above, not with the API. The
  package's value is the registry it deletes, and that argument has to land before
  the signatures mean anything.
