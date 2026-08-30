<?php

use Composer\Autoload\ClassLoader;
use Tests\Fixtures\JsonSchemaFixture;
use Tests\Fixtures\Kinds;
use Tests\Fixtures\Palette;
use Tests\Fixtures\SchemaFixture;
use Zerotoprod\AttributeCatalog\AttributeCatalog;
use Zerotoprod\AttributeCatalog\Source;

/**
 * The fixture set most invariants are read against: every target kind, a
 * repeated attribute, an enum, and an attribute hierarchy.
 */
function catalog(): AttributeCatalog
{
    return AttributeCatalog::scan(Source::classes([
        Kinds::class,
        Palette::class,
        SchemaFixture::class,
        JsonSchemaFixture::class,
    ]));
}

/**
 * The composer autoloader this process is running under.
 */
function classLoader(): ClassLoader
{
    foreach (spl_autoload_functions() as $autoloader) {
        if (is_array($autoloader) && $autoloader[0] instanceof ClassLoader) {
            return $autoloader[0];
        }
    }

    throw new RuntimeException('Composer autoloader is not registered.');
}
