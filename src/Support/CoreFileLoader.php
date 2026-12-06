<?php

declare(strict_types=1);

namespace Naf\Support;

/**
 * Resolves the conventional layout of an application root or an installed plugin.
 *
 * Both the `app/` and the `src/` spelling are accepted for every resource, and
 * views may additionally live in a top-level `views/` directory. Candidates are
 * probed in order and the first existing one wins, so a package is never loaded
 * from two competing locations at once.
 */
/** @internal Framework implementation; use the documented application and plugin APIs. */
final class CoreFileLoader
{
    /** @var list<string> */
    public const array CONFIG_SOURCE_FILES = ['app/config_sources.php', 'src/config_sources.php'];

    /** @var list<string> */
    public const array CONFIG_FILES = ['app/config.php', 'src/config.php'];

    /** @var list<string> */
    public const array ROUTE_FILES = ['app/routes.php', 'src/routes.php'];

    /** @var list<string> */
    public const array PLUGIN_FILES = ['app/plugins.php', 'src/plugins.php'];

    /** @var list<string> */
    public const array FUNCTION_FILES = ['app/functions.php', 'src/functions.php'];

    /** @var list<string> */
    public const array VIEW_HELPER_FILES = ['app/view_helpers.php', 'src/view_helpers.php'];

    /**
     * `src/views` keeps priority so installed plugins behave exactly as before.
     *
     * @var list<string>
     */
    public const array VIEW_PATHS = ['src/views', 'views', 'app/views'];

    /** @var list<string> */
    public const array BOOTSTRAP_FILES = ['bootstrap.php'];

    /**
     * Resolve the first existing file below $root
     *
     * @param string|null  $root       Absolute root directory, or null when unknown
     * @param list<string> $candidates Relative candidates, in order of precedence
     *
     * @return string|null Absolute path, or null when no candidate exists
     */
    public static function file(?string $root, array $candidates): ?string
    {
        return self::resolve($root, $candidates, is_file(...));
    }

    /**
     * Resolve the first existing directory below $root
     *
     * @param string|null  $root       Absolute root directory, or null when unknown
     * @param list<string> $candidates Relative candidates, in order of precedence
     *
     * @return string|null Absolute path, or null when no candidate exists
     */
    public static function directory(?string $root, array $candidates): ?string
    {
        return self::resolve($root, $candidates, is_dir(...));
    }

    /** @return array<string, string> Relative to the package, including when the build is relocated. */
    public static function resources(string $root): array
    {
        $paths = [
            'config'    => self::file($root, self::CONFIG_FILES),
            'sources'   => self::file($root, self::CONFIG_SOURCE_FILES),
            'routes'    => self::file($root, self::ROUTE_FILES),
            'views'     => self::directory($root, self::VIEW_PATHS),
            'functions' => self::file($root, self::FUNCTION_FILES),
            'helpers'   => self::file($root, self::VIEW_HELPER_FILES),
            'bootstrap' => self::file($root, self::BOOTSTRAP_FILES),
        ];
        $offset = strlen(rtrim($root, '/\\')) + 1;

        return array_map(static fn(string $path): string => substr($path, $offset), array_filter($paths));
    }

    /** @param array<string, string>|null $resources Null discovers the layout, an empty list declares no files. */
    public static function createPlugin(string $package, string $root, ?array $resources = null): Plugin
    {
        $plugin = new Plugin($package);
        $resources ??= self::resources($root);
        $prefix = rtrim($root, '/\\') . '/';

        if (isset($resources['config'])) {
            $plugin->addConfigPath($prefix . $resources['config']);
        }
        if (isset($resources['sources'])) {
            $plugin->addConfigSourceFile($prefix . $resources['sources']);
        }
        if (isset($resources['routes'])) {
            $plugin->addRouteFile($prefix . $resources['routes']);
        }
        if (isset($resources['views'])) {
            $plugin->addViewPath($prefix . $resources['views']);
        }
        if (isset($resources['functions'])) {
            $plugin->addFunctionFile($prefix . $resources['functions']);
        }
        if (isset($resources['helpers'])) {
            $plugin->addViewHelperFile($prefix . $resources['helpers']);
        }
        if (isset($resources['bootstrap'])) {
            $plugin->setBootstrapFile($prefix . $resources['bootstrap']);
        }

        return $plugin;
    }

    /**
     * @param list<string>          $candidates
     * @param callable(string):bool $exists
     */
    private static function resolve(?string $root, array $candidates, callable $exists): ?string
    {
        if ($root === null || trim($root) === '') {
            return null;
        }

        foreach ($candidates as $candidate) {
            $path = rtrim($root, '/\\') . '/' . ltrim($candidate, '/\\');

            if ($exists($path)) {
                return $path;
            }
        }

        return null;
    }
}
