<?php
declare(strict_types=1);

namespace LabPress\Service;

use Closure;
use LabPress\Contracts\I18nInterface;
use LabPress\Contracts\MediaInterface;
use LabPress\Contracts\SearchInterface;
use RuntimeException;
use Throwable;

/**
 * Lazy service container with replaceable providers.
 *
 * Built-in services always have a default implementation. A plugin provides a
 * class/factory with a priority; lower numbers win. `replace()` is reserved for
 * explicit site configuration and rejects later normal providers for that name.
 */
final class Container
{
    /** @var array<string,array{contract:string,default:?string}> */
    private array $definitions;
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $providers = [];
    /** @var array<string,array{object:object,provider:?array<string,mixed>,priority:int}> */
    private array $instances = [];
    /** @var array<string,bool> */
    private array $explicitReplace = [];
    /** @var array<string,bool> */
    private array $resolving = [];
    private bool $configLoaded = false;
    private int $counter = 0;

    /**
     * @param array<string,array{contract:string,default:?string}>|null $definitions
     */
    public function __construct(?array $definitions = null)
    {
        $this->definitions = $definitions ?? self::defaultDefinitions();
    }

    /**
     * @return array<string,array{contract:string,default:?string}>
     */
    public static function defaultDefinitions(): array
    {
        return [
            'i18n' => ['contract' => I18nInterface::class, 'default' => CoreI18n::class],
            'media' => ['contract' => MediaInterface::class, 'default' => CoreMedia::class],
            'search' => ['contract' => SearchInterface::class, 'default' => CoreSearch::class],
        ];
    }

    /**
     * @param class-string|Closure|callable $provider
     * @param array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string} $options
     */
    public function provide(string $name, mixed $provider, array $options = []): void
    {
        $this->bootConfig();
        $this->addProvider($name, $provider, $options, false);
    }

    /**
     * @param class-string|Closure|callable $provider
     * @param array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string} $options
     */
    public function replace(string $name, mixed $provider, array $options = []): void
    {
        $this->bootConfig();
        $this->addProvider($name, $provider, $options, true);
    }

    public function get(string $name): object
    {
        $name = $this->normalizeName($name);
        $this->bootConfig();
        if (!isset($this->definitions[$name])) {
            throw new ServiceNotAvailableException('Unknown service: ' . $name);
        }
        if (isset($this->instances[$name])) {
            return $this->instances[$name]['object'];
        }
        if (isset($this->resolving[$name])) {
            throw new RuntimeException('Circular service resolution: ' . $name);
        }

        $this->resolving[$name] = true;
        try {
            $provider = $this->providers[$name][0] ?? null;
            if ($provider !== null) {
                $object = $this->instantiate($name, $provider);
                $this->instances[$name] = [
                    'object' => $object,
                    'provider' => $provider,
                    'priority' => (int)$provider['priority'],
                ];
                return $object;
            }

            $default = $this->definitions[$name]['default'] ?? null;
            if ($default === null || !class_exists($default)) {
                throw new ServiceNotAvailableException('No provider or default implementation for service: ' . $name);
            }
            $object = new $default();
            $this->assertContract($name, $object);
            $this->instances[$name] = ['object' => $object, 'provider' => null, 'priority' => 0];
            return $object;
        } finally {
            unset($this->resolving[$name]);
        }
    }

    public function has(string $name): bool
    {
        $name = trim($name);
        if ($name === '') {
            return false;
        }
        $this->bootConfig();
        if (!isset($this->definitions[$name])) {
            return false;
        }
        return isset($this->providers[$name][0]) || !empty($this->definitions[$name]['default']);
    }

    public function teardown(string $name): bool
    {
        $name = trim($name);
        if (!isset($this->instances[$name])) {
            return false;
        }
        $object = $this->instances[$name]['object'];
        unset($this->instances[$name]);
        if (method_exists($object, 'teardown')) {
            try {
                $object->teardown();
            } catch (Throwable) {
                return false;
            }
        }
        return true;
    }

    /**
     * Remove every provider owned by a plugin and tear down its active instance.
     */
    public function withdrawOwner(string $owner): void
    {
        $owner = trim($owner);
        if ($owner === '') {
            return;
        }
        foreach ($this->providers as $name => $providers) {
            $kept = [];
            $removed = false;
            foreach ($providers as $provider) {
                if ((string)($provider['owner'] ?? '') === $owner) {
                    $removed = true;
                } else {
                    $kept[] = $provider;
                }
            }
            if (!$removed) {
                continue;
            }
            $this->providers[$name] = $kept;
            if (($this->instances[$name]['provider']['owner'] ?? '') === $owner) {
                $this->teardown($name);
            }
            if (($this->instances[$name]['provider'] ?? null) === null && $kept === []) {
                unset($this->instances[$name]);
            }
            if (($this->explicitReplace[$name] ?? false) && $kept === []) {
                unset($this->explicitReplace[$name]);
            }
        }
    }

    /**
     * @return array<int,string>
     */
    public function names(): array
    {
        $this->bootConfig();
        return array_keys($this->definitions);
    }

    /**
     * @return array<int,string>
     */
    public function providersFor(string $name): array
    {
        $this->bootConfig();
        return array_map(
            static fn(array $provider): string => (string)($provider['label'] ?? ''),
            $this->providers[$name] ?? []
        );
    }

    /**
     * Read-only snapshot for the debug panel.
     *
     * @return array<int,array{name:string,contract:string,default:?string,active:?string,active_provider:?string,providers:array<int,array{id:string,label:string,priority:int,owner:string}>}>
     */
    public function inspect(): array
    {
        $this->bootConfig();
        $snapshot = [];
        foreach ($this->definitions as $name => $definition) {
            $providers = [];
            foreach ($this->providers[$name] ?? [] as $provider) {
                $providers[] = [
                    'id' => (string)($provider['id'] ?? ''),
                    'label' => (string)($provider['label'] ?? ''),
                    'priority' => (int)($provider['priority'] ?? 0),
                    'owner' => (string)($provider['owner'] ?? ''),
                ];
            }
            $snapshot[] = [
                'name' => $name,
                'contract' => (string)$definition['contract'],
                'default' => $definition['default'] ?? null,
                'active' => isset($this->instances[$name]) ? get_debug_type($this->instances[$name]['object']) : null,
                'active_provider' => isset($this->instances[$name]) ? (string)($this->instances[$name]['provider']['label'] ?? '') : null,
                'providers' => $providers,
            ];
        }
        return $snapshot;
    }

    public function reset(): void
    {
        foreach (array_keys($this->instances) as $name) {
            $this->teardown($name);
        }
        $this->providers = [];
        $this->instances = [];
        $this->explicitReplace = [];
        $this->resolving = [];
        $this->configLoaded = false;
    }

    /**
     * @param class-string|Closure|callable $provider
     * @param array{priority?:int,params?:array<int,mixed>,plugin?:string,contract?:string,id?:string} $options
     */
    private function addProvider(string $name, mixed $provider, array $options, bool $replace): void
    {
        $name = $this->normalizeName($name);
        if (!is_string($provider) && !($provider instanceof Closure) && !is_callable($provider)) {
            throw new RuntimeException('Service provider must be a class name, closure, or callable.');
        }
        $contract = trim((string)($options['contract'] ?? ''));
        if (!isset($this->definitions[$name])) {
            if ($contract === '' || !interface_exists($contract)) {
                throw new RuntimeException('Unknown service and missing contract: ' . $name);
            }
            $this->definitions[$name] = ['contract' => $contract, 'default' => null];
        }
        if ($replace && isset($this->explicitReplace[$name]) && !$this->isSameProvider($name, $provider, $options)) {
            throw new ServiceConflictException('Service already explicitly replaced: ' . $name);
        }
        if (!$replace && isset($this->explicitReplace[$name])) {
            throw new ServiceConflictException('Service is locked by explicit replace: ' . $name);
        }

        $priority = (int)($options['priority'] ?? 10);
        if ($priority < 0 || $priority > 1000) {
            throw new RuntimeException('Service priority must be between 0 and 1000.');
        }
        $entry = [
            'id' => (string)($options['id'] ?? ('service-' . ++$this->counter)),
            'provider' => $provider,
            'priority' => $priority,
            'owner' => (string)($options['plugin'] ?? ''),
            'params' => is_array($options['params'] ?? null) ? array_values($options['params']) : [],
            'label' => is_string($provider) ? $provider : 'factory',
        ];
        if ($replace) {
            $this->providers[$name] = [$entry];
            $this->explicitReplace[$name] = true;
        } else {
            $this->providers[$name][] = $entry;
            usort($this->providers[$name], static function (array $a, array $b): int {
                return [$a['priority'], $a['id']] <=> [$b['priority'], $b['id']];
            });
        }
        if (isset($this->instances[$name])) {
            $this->teardown($name);
            unset($this->instances[$name]);
        }
    }

    /**
     * @param class-string|Closure|callable $provider
     * @param array<string,mixed> $options
     */
    private function isSameProvider(string $name, mixed $provider, array $options): bool
    {
        $current = $this->providers[$name][0] ?? null;
        return $current !== null && $current['provider'] === $provider && (string)($current['owner'] ?? '') === (string)($options['plugin'] ?? '');
    }

    /**
     * @param array<string,mixed> $provider
     */
    private function instantiate(string $name, array $provider): object
    {
        $value = $provider['provider'];
        if ($value instanceof Closure || (!is_string($value) && is_callable($value))) {
            $object = $value($this);
            if (!is_object($object)) {
                throw new RuntimeException('Service factory must return an object: ' . $name);
            }
        } else {
            $class = ltrim((string)$value, '\\');
            if (!class_exists($class)) {
                throw new RuntimeException('Service class not found: ' . $class);
            }
            $params = (array)($provider['params'] ?? []);
            $object = $params === [] ? new $class() : new $class(...$params);
        }
        $this->assertContract($name, $object);
        return $object;
    }

    private function assertContract(string $name, object $object): void
    {
        $contract = $this->definitions[$name]['contract'] ?? '';
        if ($contract === '' || !interface_exists($contract)) {
            throw new RuntimeException('Service contract not defined: ' . $name);
        }
        if (!$object instanceof $contract) {
            throw new RuntimeException('Service ' . $name . ' must implement ' . $contract . '; got ' . get_debug_type($object));
        }
    }

    private function normalizeName(string $name): string
    {
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z][a-z0-9_.-]{1,63}$/', $name)) {
            throw new RuntimeException('Invalid service name: ' . $name);
        }
        return $name;
    }

    private function bootConfig(): void
    {
        if ($this->configLoaded) {
            return;
        }
        $this->configLoaded = true;
        $root = defined('LABPRESS_STORAGE') ? LABPRESS_STORAGE : dirname(__DIR__, 2) . '/storage';
        $file = $root . '/config/services.php';
        if (!is_file($file)) {
            return;
        }
        $config = require $file;
        if (!is_array($config)) {
            throw new RuntimeException('storage/config/services.php must return an array.');
        }
        foreach ($config as $name => $entry) {
            if (!is_string($name) || !is_array($entry)) {
                throw new RuntimeException('Invalid service config entry.');
            }
            $provider = $entry['class'] ?? $entry['provider'] ?? null;
            if (!is_string($provider) && !($provider instanceof Closure) && !is_callable($provider)) {
                throw new RuntimeException('Service config needs class/provider: ' . $name);
            }
            $this->addProvider($name, $provider, [
                'priority' => (int)($entry['priority'] ?? 100),
                'params' => is_array($entry['params'] ?? null) ? array_values($entry['params']) : [],
                'plugin' => 'config',
                'contract' => (string)($entry['contract'] ?? ''),
                'id' => 'config-' . $name,
            ], true);
        }
    }
}
