<?php
declare(strict_types=1);

namespace LabPress;

use LabPress\Service\Container;

/**
 * Public service container facade.
 *
 * Plugin code should use this during plugin boot:
 *
 *   Services::provide('i18n', MyI18n::class, ['priority' => 20]);
 *   $i18n = Services::get('i18n');
 */
final class Services
{
    private static ?Container $container = null;

    public static function container(): Container
    {
        return self::$container ??= new Container();
    }

    /**
     * @param class-string|\Closure|callable $provider
     * @param array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string} $options
     */
    public static function provide(string $name, mixed $provider, array $options = []): void
    {
        self::container()->provide($name, $provider, self::withOwner($options));
    }

    /**
     * Explicit override, normally from storage/config/services.php.
     *
     * @param class-string|\Closure|callable $provider
     * @param array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string} $options
     */
    public static function replace(string $name, mixed $provider, array $options = []): void
    {
        self::container()->replace($name, $provider, self::withOwner($options));
    }

    public static function get(string $name): object
    {
        return self::container()->get($name);
    }

    public static function has(string $name): bool
    {
        return self::container()->has($name);
    }

    public static function teardown(string $name): bool
    {
        return self::container()->teardown($name);
    }

    /**
     * Called when a plugin is deactivated/uninstalled.
     */
    public static function withdrawOwner(string $slug): void
    {
        self::container()->withdrawOwner($slug);
    }

    /**
     * @return array<int,string>
     */
    public static function names(): array
    {
        return self::container()->names();
    }

    public static function reset(): void
    {
        self::$container = null;
    }

    /**
     * @return array<int,array{name:string,contract:string,default:?string,active:?string,active_provider:?string,providers:array<int,array{id:string,label:string,priority:int,owner:string}>}>
     */
    public static function inspect(): array
    {
        return self::container()->inspect();
    }

    /**
     * @param array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string} $options
     * @return array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string}
     */
    private static function withOwner(array $options): array
    {
        if (empty($options['plugin']) && class_exists(\LabPress\Plugin\Manager::class)) {
            $current = \LabPress\Plugin\Manager::current();
            if ($current !== null) {
                $options['plugin'] = $current;
            }
        }
        return $options;
    }
}
