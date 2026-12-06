<div align="center" style="text-align: center">

![NAF](src/Resources/images/naf-logo-small-square.png)

[![NAF Build & Test](https://github.com/nafphp/framework/actions/workflows/php.yml/badge.svg)](https://github.com/nafphp/framework/actions/workflows/php.yml)

</div>

---

# NAF

> **"As simple as possible, as flexible as necessary."**

**NAF** is a modern, lightweight PHP microframework designed for real-world projects:  
fast, minimal, extendable, and now fully embracing modern PHP standards like PSR-3, PSR-4, PSR-7, PSR-11, and PSR-18.

It builds on native PHP features and lets you stay in control:  
**Use only what you need, and extend freely when you want.**

> 🧩 NAF provides a minimal core with a clean plugin architecture.  
> Everything beyond routing and dispatching, such as sessions, views, forms, or database, is handled by optional plugins.  
> You get full control over what your app includes, and nothing more.

## Documentation

**[Read the documentation →](https://nafphp.github.io/docs/)**

NAF is a small core with plugins around it. What each plugin does, how it is configured and
what it needs is in the documentation. Not sure which packages you need?
[Start here](https://nafphp.github.io/docs/choosing-packages/).

## Install

```bash
composer require naf/framework
```

## Choose which services to share

The default container builds a fresh object for each unregistered concrete dependency.
To reuse one service across several constructors, register just that class in the host
bootstrap. The factory runs on first use and still receives autowired dependencies via
`make()`.

```php
use App\Services\ReportFormatter;
use function Naf\app;

$container = app()->container();
$container->set(ReportFormatter::class, static fn() => $container->make(ReportFormatter::class));
```

Constructor injection and `get(ReportFormatter::class)` now share the instance.
A direct `make(ReportFormatter::class)` still builds a fresh one. For eager registration
of an unbound class, use `make(ReportFormatter::class, singleton: true)`.

The lifetime is the container's. A worker or an app that handles multiple requests can
keep the instance and its dependencies across users or jobs. Only share services whose
entire dependency tree is safe for that lifetime. Replacing or removing a binding affects
future lookups. Objects already injected into other services keep their references.

See [dependency injection](https://nafphp.github.io/docs/dependency-injection/) for
explicit arguments, interface bindings and custom containers.

## Prepare plugin declarations with Composer

Add the following entry to the **application** `composer.json`. Composer runs scripts from
the root project. Keep any other handlers for this event.

```json
{
  "scripts": {
    "post-autoload-dump": "@php -r \"require 'vendor/autoload.php'; Naf\\Support\\PluginDeclarations::generate();\""
  }
}
```

Run `composer dump-autoload` once. Normal installs and updates run the same hook, including
`--no-dev`. A fresh PHP process reads the newly installed packages through the project's
autoloader. Adjust its path if you use a custom vendor directory. If a build skips scripts or
autoload generation, run the dump with scripts enabled before deploying.

Composer atomically replaces `vendor/composer/naf-plugins-v1.php`. Ship it alongside the
matching packages. It holds package references, relative resource paths and boot hints for
fixed distributions. A missing file or a different package reference falls back to discovery.
Rebuild after changing a fixed package's layout or boot hints, even at the same version.
Restart long-running workers after deployment and reload PHP if opcode timestamps are disabled.

Path repositories, linked packages and source checkouts keep live discovery. For a directory
mounted over an installed distribution, set `NAF_LIVE_PLUGINS=vendor/one,vendor/two` in the
application's `.env.local` or in the environment visible to PHP. Use `*` for all packages.
The host order and dependency graph are evaluated on each boot. Configuration, routes and
plugin code still execute normally. Runtime discovery needs no writes or cache service.

## License

MIT.
