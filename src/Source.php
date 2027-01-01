<?php

namespace Zerotoprod\AttributeCatalog;

use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Zerotoprod\AttributeCatalog\Exceptions\UnreadableClassException;

/**
 * A set of classes, however that set was computed.
 *
 * @phpstan-import-type Locations from AttributeCatalog
 * @link https://github.com/zero-to-prod/attribute-catalog
 */
final readonly class Source
{
    /**
     * @param  list<class-string>  $classes
     * @param  Locations  $locations
     */
    private function __construct(
        public array $classes = [],
        public array $locations = [],
    ) {}

    /**
     * A literal list.
     *
     * @param  list<class-string>  $classes
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public static function classes(array $classes): self
    {
        return new self($classes);
    }

    /**
     * Every class under a namespace prefix, via the registered composer autoloader.
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public static function classmap(string $prefix): self
    {
        $ClassLoader = self::classLoader();

        if (! $ClassLoader instanceof ClassLoader) {
            return new self;
        }

        $classes = [];

        foreach (array_keys($ClassLoader->getClassMap()) as $class) {
            if (str_starts_with($class, $prefix) && self::declares($class)) {
                $classes[$class] = true;
            }
        }

        foreach ($ClassLoader->getPrefixesPsr4() as $namespace => $directories) {
            if (! str_starts_with($namespace, $prefix) && ! str_starts_with($prefix, $namespace)) {
                continue;
            }

            foreach ($directories as $directory) {
                foreach (self::classesIn($directory, $namespace, $prefix) as $class) {
                    $classes[$class] = true;
                }
            }
        }

        $classes = array_keys($classes);
        sort($classes);

        return new self($classes);
    }

    /**
     * Locations written by `Catalog::compile()`.
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public static function compiled(string $path): self
    {
        if (! is_file($path)) {
            throw new UnreadableClassException("Compiled catalog not found: $path");
        }

        /** @var Locations $locations */
        $locations = require $path;

        return new self([], $locations);
    }

    /**
     * @link https://github.com/zero-to-prod/attribute-catalog
     */
    public function with(self $Source): self
    {
        return new self(
            array_values(array_unique([...$this->classes, ...$Source->classes])),
            AttributeCatalog::merge($this->locations, $Source->locations),
        );
    }

    private static function classLoader(): ?ClassLoader
    {
        foreach (spl_autoload_functions() as $autoloader) {
            if (is_array($autoloader) && $autoloader[0] instanceof ClassLoader) {
                return $autoloader[0];
            }
        }

        return null;
    }

    /**
     * Derive a class name per `.php` file from its path, skipping any file that
     * does not declare the class its path implies.
     *
     * The prefix is applied to the derived name *before* the class is loaded: a
     * file outside the prefix is never included, so a walk cannot run the
     * side effects of a file it was not asked about.
     *
     * @return list<class-string>
     */
    private static function classesIn(string $directory, string $namespace, string $prefix): array
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);

        if (! is_dir($directory)) {
            return [];
        }

        $classes = [];

        /** @var iterable<SplFileInfo> $Files */
        $Files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($Files as $File) {
            if (! $File->isFile() || $File->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($File->getPathname(), strlen($directory) + 1, -4);
            $class = $namespace.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);

            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            if (self::declares($class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * Whether this name resolves to something reflectable.
     *
     * Composer includes a file every time a lookup for it fails, so a file that
     * does not declare the class its path implies would be included once per
     * walk — and the second include is a fatal redeclaration of whatever it
     * *does* declare. Asking once per process is what makes a repeated
     * `classmap()` safe.
     *
     * @phpstan-assert-if-true  class-string  $class
     */
    private static function declares(string $class): bool
    {
        /** @var array<string, bool> $probed */
        static $probed = [];

        return $probed[$class] ??= class_exists($class) || interface_exists($class, false);
    }
}
