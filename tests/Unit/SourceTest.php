<?php

use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Palette;
use Zerotoprod\AttributeCatalog\Source;

it('reads classes out of the composer classmap', function (): void {
    expect(Source::classmap('PHPUnit\\Framework\\Attributes\\')->classes)
        ->toContain(Test::class);
});

it('returns nothing when composer is not the registered autoloader', function (): void {
    $autoloaders = spl_autoload_functions();

    foreach ($autoloaders as $autoloader) {
        spl_autoload_unregister($autoloader);
    }

    try {
        $Source = Source::classmap('Tests\\Fixtures\\');
    } finally {
        foreach ($autoloaders as $autoloader) {
            spl_autoload_register($autoloader);
        }
    }

    expect($Source->classes)->toBeEmpty();
});

it('skips a psr-4 directory that is not there', function (): void {
    $ClassLoader = classLoader();
    $ClassLoader->addPsr4('Tests\\Fixtures\\Absent\\', __DIR__.'/no-such-directory');

    try {
        expect(Source::classmap('Tests\\Fixtures\\')->classes)->toContain(Palette::class);
    } finally {
        $ClassLoader->setPsr4('Tests\\Fixtures\\Absent\\', []);
    }
});

it('skips a file that is not php, and one that does not declare the class its path implies', function (): void {
    expect(Source::classmap('Tests\\Fixtures\\')->classes)
        ->not->toContain('Tests\\Fixtures\\Stray\\Mismatch')
        ->and(Source::classmap('Tests\\Fixtures\\')->classes)
        ->not->toContain('Tests\\Fixtures\\Stray\\notes');
});
