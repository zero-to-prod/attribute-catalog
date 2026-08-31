<?php

use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\ApiSchema;
use Tests\Fixtures\BaseFixture;
use Tests\Fixtures\ChildFixture;
use Tests\Fixtures\ExplodingFixture;
use Tests\Fixtures\JsonSchemaFixture;
use Tests\Fixtures\Kinds;
use Tests\Fixtures\Misplaced;
use Tests\Fixtures\MisplacedFixture;
use Tests\Fixtures\OrderOne;
use Tests\Fixtures\OrderTwo;
use Tests\Fixtures\Palette;
use Tests\Fixtures\PlainClass;
use Tests\Fixtures\SchemaFixture;
use Tests\Fixtures\Table;
use Tests\Fixtures\Tagged;
use Tests\Fixtures\TaggingTrait;
use Tests\Fixtures\ThemeLabel;
use Tests\Fixtures\TraitUser;
use Tests\Fixtures\VendorTagged;
use Zerotoprod\AttributeCatalog\AttributeCatalog;
use Zerotoprod\AttributeCatalog\Exceptions\MisplacedAttributeException;
use Zerotoprod\AttributeCatalog\Exceptions\NotAnAttributeException;
use Zerotoprod\AttributeCatalog\Exceptions\TagNotFoundException;
use Zerotoprod\AttributeCatalog\Exceptions\UnreadableClassException;
use Zerotoprod\AttributeCatalog\Source;
use Zerotoprod\AttributeCatalog\Tag;
use Zerotoprod\AttributeCatalog\Target;

it('catalogues an ordinary class, with no interface, base class or registration', function (): void {
    $Tag = catalog()->attribute(Tagged::class)->class(Kinds::class, null)->one();

    expect(class_implements(Tagged::class))->toBe([])
        ->and(class_parents(Tagged::class))->toBe([])
        ->and($Tag->attribute->note)->toBe('classDeclaration');
});

it('refuses a class that carries no #[Attribute]', function (): void {
    expect(fn (): mixed => catalog()->attribute(PlainClass::class))
        ->toThrow(NotAnAttributeException::class);
});

it('catalogues a vendor-declared attribute exactly like an application one', function (): void {
    $Tag = AttributeCatalog::scan(Source::classes([VendorTagged::class]))
        ->attribute(Test::class)
        ->class(VendorTagged::class, 'fromVendor')
        ->one();

    expect($Tag->kind)->toBe(Target::method)
        ->and($Tag->class)->toBe(VendorTagged::class);
});

it('yields one tag per occurrence, not per target', function (): void {
    $tags = catalog()->attribute(Tagged::class)->class(Palette::class, 'dark')->all();

    expect($tags)->toHaveCount(2)
        ->and(array_map(static fn (Tag $Tag): string => $Tag->attribute->note, $tags))
        ->toBe(['first', 'second']);
});

it('carries the payload, the reflector and the location together', function (): void {
    $Tag = catalog()->attribute(ThemeLabel::class)->class(Palette::class, 'light')->one();

    expect($Tag->attribute->label)->toBe('Light')
        ->and($Tag->target::class)->toBe(ReflectionClassConstant::class)
        ->and($Tag->kind)->toBe(Target::enumCase)
        ->and($Tag->class)->toBe(Palette::class)
        ->and($Tag->member)->toBe('light')
        ->and($Tag->value())->toBe(Palette::light);
});

it('starts every query from the attribute name', function (): void {
    $Catalog = catalog();

    expect($Catalog->attribute(ThemeLabel::class)->all())->toHaveCount(2)
        ->and($Catalog->attribute(Table::class)->all())->toHaveCount(1);
});

it('narrows by attribute, then class, then member', function (): void {
    $Catalog = catalog();

    expect($Catalog->attribute(Tagged::class)->all())->toHaveCount(7)
        ->and($Catalog->attribute(Tagged::class)->on(Kinds::class)->all())->toHaveCount(5)
        ->and($Catalog->attribute(Tagged::class)->class(Kinds::class, 'name')->all())->toHaveCount(1)
        ->and($Catalog->attribute(Tagged::class)->on(Kinds::class)->kind(Target::parameter)->all())->toHaveCount(1);
});

it('lets the caller choose cardinality', function (): void {
    $Catalog = catalog();

    expect($Catalog->attribute(Tagged::class)->class(Kinds::class, 'untouched')->all())->toBeEmpty()
        ->and($Catalog->attribute(Tagged::class)->class(Kinds::class, 'untouched')->first())->toBeNull()
        ->and(fn (): Tag => $Catalog->attribute(Tagged::class)->class(Kinds::class, 'untouched')->one())
        ->toThrow(TagNotFoundException::class);
});

it('matches exactly with of() and folds the hierarchy only with instancesOf()', function (): void {
    $Catalog = catalog();
    $class = static fn (Tag $Tag): string => $Tag->class;

    expect(array_map($class, $Catalog->attribute(ApiSchema::class)->all()))
        ->toBe([SchemaFixture::class])
        ->and(array_map($class, $Catalog->instancesOf(ApiSchema::class)->all()))
        ->toBe([SchemaFixture::class, JsonSchemaFixture::class]);
});

it('resolves a family once and reuses the verdict', function (): void {
    $Catalog = catalog();

    expect($Catalog->instancesOf(ApiSchema::class)->all())
        ->toHaveCount(2)
        ->and($Catalog->instancesOf(ApiSchema::class)->all())
        ->toHaveCount(2);
});

it('rejects an occurrence outside the attribute\'s declared flags', function (): void {
    expect(fn (): mixed => AttributeCatalog::scan(Source::classes([MisplacedFixture::class]))->attribute(Misplaced::class))
        ->toThrow(MisplacedAttributeException::class);
});

it('visits every declaration once, however often the source names it', function (): void {
    expect(AttributeCatalog::scan(Source::classes([Kinds::class, Kinds::class]))->attribute(Tagged::class)->all())
        ->toHaveCount(5);
});

it('keys inherited and trait members by their declaring class', function (): void {
    $Catalog = AttributeCatalog::scan(Source::classes([BaseFixture::class, ChildFixture::class, TraitUser::class]));

    expect($Catalog->attribute(Tagged::class)->on(BaseFixture::class)->all())->toHaveCount(3)
        ->and($Catalog->attribute(Tagged::class)->on(ChildFixture::class)->all())->toBeEmpty()
        ->and($Catalog->attribute(Tagged::class)->on(TraitUser::class)->all())->toHaveCount(1);
});

it('does not scan a trait as a source', function (): void {
    expect(AttributeCatalog::scan(Source::classes([TaggingTrait::class]))->attribute(Tagged::class)->all())->toBeEmpty();
});

it('returns source order, then declaration order', function (): void {
    $tags = AttributeCatalog::scan(Source::classes([OrderTwo::class, OrderOne::class]))->attribute(Tagged::class)->all();

    expect(array_map(static fn (Tag $Tag): string => $Tag->attribute->note, $tags))
        ->toBe(['two.alpha', 'two.beta', 'one.alpha', 'one.beta']);
});

it('constructs nothing until it is queried, and never twice', function (): void {
    $Catalog = AttributeCatalog::scan(Source::classes([ExplodingFixture::class, Kinds::class]));

    expect($Catalog->attribute(Tagged::class)->class(Kinds::class, 'name')->one())
        ->toBe($Catalog->attribute(Tagged::class)->class(Kinds::class, 'name')->one());
});

it('answers no question about absence', function (): void {
    $Catalog = catalog();

    expect($Catalog->attribute(Tagged::class)->class(Kinds::class, 'untagged')->first())->toBeNull()
        ->and(array_map(static fn (Tag $Tag): ?string => $Tag->member, $Catalog->attribute(ThemeLabel::class)->all()))
        ->toBe(['light', 'system']);
});

it('answers the same from a classmap as from a literal list', function (): void {
    $member = static fn (Tag $Tag): ?string => $Tag->member;

    expect(array_map($member, AttributeCatalog::scan(Source::classmap('Tests\\Fixtures\\'))->attribute(ThemeLabel::class)->all()))
        ->toBe(array_map($member, AttributeCatalog::scan(Source::classes([Palette::class]))->attribute(ThemeLabel::class)->all()));
});

it('rejects a source that names a class it cannot reflect', function (): void {
    /** @phpstan-ignore argument.type */
    expect(fn (): AttributeCatalog => AttributeCatalog::scan(Source::classes(['Tests\\Fixtures\\NoSuchClass'])))
        ->toThrow(UnreadableClassException::class);
});

it('combines sources and answers identically once compiled', function (): void {
    $Catalog = AttributeCatalog::scan(Source::classes([Palette::class])->with(Source::classes([Kinds::class])));
    $path = sys_get_temp_dir().'/attribute-catalog-'.getmypid().'.php';
    $member = static fn (Tag $Tag): ?string => $Tag->member;

    $Catalog->compile($path);

    try {
        $Compiled = AttributeCatalog::scan(Source::compiled($path));

        expect(array_map($member, $Compiled->attribute(Tagged::class)->all()))
            ->toBe(array_map($member, $Catalog->attribute(Tagged::class)->all()))
            ->and($Compiled->attribute(Table::class)->class(Kinds::class, null)->one()->attribute->name)
            ->toBe('kinds');
    } finally {
        unlink($path);
    }
});

it('still validates placement against a compiled catalog', function (): void {
    $path = sys_get_temp_dir().'/attribute-catalog-misplaced-'.getmypid().'.php';
    AttributeCatalog::scan(Source::classes([MisplacedFixture::class]))->compile($path);

    try {
        expect(fn (): mixed => AttributeCatalog::scan(Source::compiled($path))->attribute(Misplaced::class))
            ->toThrow(MisplacedAttributeException::class);
    } finally {
        unlink($path);
    }
});

it('rejects a compiled source that is not there', function (): void {
    expect(fn (): Source => Source::compiled(sys_get_temp_dir().'/attribute-catalog-absent.php'))
        ->toThrow(UnreadableClassException::class);
});

it('answers two queries against one catalog identically', function (): void {
    $Query = catalog()->attribute(Tagged::class);

    expect($Query->all())->toHaveCount(7)
        ->and($Query->on(Kinds::class)->all())->toHaveCount(5)
        ->and($Query->all())->toHaveCount(7);
});

it('resolves what each kind of declaration holds', function (): void {
    $Catalog = catalog();

    expect($Catalog->attribute(Tagged::class)->class(Kinds::class, 'version')->one()->value())->toBe(3)
        ->and($Catalog->attribute(Tagged::class)->class(Kinds::class, 'name')->one()->value())->toBe('kinds')
        ->and($Catalog->attribute(Tagged::class)->class(Kinds::class, 'handle')->one()->value())->toBeNull()
        ->and($Catalog->attribute(Tagged::class)->class(Kinds::class, null)->one()->value())->toBeNull();
});

it('refuses an attribute name that does not resolve to a class', function (): void {
    /** @phpstan-ignore argument.type */
    expect(fn (): mixed => catalog()->attribute('Tests\\Fixtures\\NoSuchAttribute'))
        ->toThrow(NotAnAttributeException::class);
});

it('reports a compiled location whose declaration has since gone', function (): void {
    $path = sys_get_temp_dir().'/attribute-catalog-stale-'.getmypid().'.php';
    file_put_contents($path, '<?php return '.var_export([
        Tagged::class => [Kinds::class => ['gone' => ['property' => 1]]],
    ], true).';');

    try {
        expect(fn (): array => AttributeCatalog::scan(Source::compiled($path))->attribute(Tagged::class)->class(Kinds::class, 'gone')->all())
            ->toThrow(UnreadableClassException::class);
    } finally {
        unlink($path);
    }
});

it('does not include parent class declarations when only child is scanned', function (): void {
    $Catalog = AttributeCatalog::scan(Source::classes([ChildFixture::class]));

    expect($Catalog->attribute(Tagged::class)->all())->toBeEmpty();
});
