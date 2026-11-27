<?php
declare(strict_types=1);

namespace LabPress\Content;

use LabPress\Admin\Registry;
use LabPress\I18n\EntityRegistry;
use LabPress\Plugin\Manager;
use RuntimeException;

/**
 * Registry for content types declared by core modules or plugins.
 */
final class ContentTypes
{
    /** @var array<string,ContentType> */
    private static array $types = [];

    /**
     * @param array<string,mixed> $definition
     * @param array{owner?:string} $options
     */
    public static function register(array $definition, array $options = []): ContentType
    {
        $key = strtolower(trim((string)($definition['key'] ?? '')));
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $key)) {
            throw new RuntimeException('Content type key is invalid: ' . $key);
        }
        $table = trim((string)($definition['table'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $table)) {
            throw new RuntimeException('Content type table is invalid: ' . $table);
        }
        $idField = trim((string)($definition['id_field'] ?? 'id'));
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $idField)) {
            throw new RuntimeException('Content type id_field is invalid: ' . $idField);
        }

        $fields = self::normalizeFields((array)($definition['fields'] ?? []));
        if ($fields === []) {
            throw new RuntimeException('Content type needs at least one field: ' . $key);
        }

        $owner = (string)($options['owner'] ?? '');
        if ($owner === '' && class_exists(Manager::class)) {
            $owner = (string)(Manager::current() ?? '');
        }

        $existing = self::$types[$key] ?? null;
        if ($existing !== null) {
            if ($existing->owner() !== '' && $existing->owner() !== $owner) {
                throw new RuntimeException('Content type is already registered by ' . $existing->owner() . ': ' . $key);
            }
            return $existing;
        }

        $admin = is_array($definition['admin'] ?? null) ? $definition['admin'] : [];
        $api = is_array($definition['api'] ?? null) ? $definition['api'] : [];
        $i18n = is_array($definition['i18n'] ?? null) ? $definition['i18n'] : [];
        $list = is_array($definition['list'] ?? null) ? $definition['list'] : [];
        $normalized = [
            'key' => $key,
            'label' => trim((string)($definition['label'] ?? $key)),
            'table' => $table,
            'id_field' => $idField,
            'fields' => $fields,
            'admin' => [
                'enabled' => (bool)($admin['enabled'] ?? true),
                'title' => (string)($admin['title'] ?? ($definition['label'] ?? $key)),
                'permission' => (string)($admin['permission'] ?? 'all'),
                'page' => (string)($admin['page'] ?? ('content-' . $key)),
            ],
            'api' => [
                'enabled' => (bool)($api['enabled'] ?? true),
                'public' => (bool)($api['public'] ?? true),
                'permission' => (string)($api['permission'] ?? 'all'),
            ],
            'i18n' => [
                'entity' => (string)($i18n['entity'] ?? $key),
            ],
            'list' => [
                'per_page' => max(1, min(100, (int)($list['per_page'] ?? 10))),
            ],
            'route' => is_array($definition['route'] ?? null) ? $definition['route'] : [],
        ];

        $type = new ContentType($normalized, $owner);
        self::$types[$key] = $type;

        $translatable = $type->translatableFields();
        if ($translatable !== []) {
            $i18nFields = [];
            foreach ($translatable as $field) {
                $i18nFields[$field] = [
                    'label' => (string)$type->field($field)['label'],
                    'source' => $field,
                    'type' => (string)$type->field($field)['type'],
                ];
            }
            EntityRegistry::register($type->i18nEntity(), [
                'label' => $type->label(),
                'table' => $type->table(),
                'id_field' => $type->idField(),
                'fields' => $i18nFields,
            ]);
        }

        if ($type->adminEnabled()) {
            ContentAdmin::register($type);
        }

        return $type;
    }

    public static function get(string $key): ?ContentType
    {
        return self::$types[strtolower(trim($key))] ?? null;
    }

    /**
     * @return array<string,ContentType>
     */
    public static function all(): array
    {
        return self::$types;
    }

    public static function removeOwner(string $owner): void
    {
        if ($owner === '') {
            return;
        }
        foreach (self::$types as $key => $type) {
            if ($type->owner() !== $owner) {
                continue;
            }
            if ($type->adminEnabled()) {
                Registry::remove($type->adminPage());
            }
            EntityRegistry::remove($type->i18nEntity());
            unset(self::$types[$key]);
        }
    }

    public static function reset(): void
    {
        self::$types = [];
    }

    /**
     * @param array<int|string,mixed> $input
     * @return array<string,array<string,mixed>>
     */
    private static function normalizeFields(array $input): array
    {
        $allowedTypes = ['text', 'textarea', 'richtext', 'number', 'boolean', 'date', 'select', 'url', 'email', 'color'];
        $fields = [];
        foreach ($input as $name => $meta) {
            if (is_int($name) && is_array($meta)) {
                $name = (string)($meta['key'] ?? '');
                $meta = array_diff_key($meta, ['key' => true]);
            }
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
                continue;
            }
            if (in_array($name, ['id', 'created_at', 'updated_at'], true)) {
                continue;
            }
            if (!is_array($meta)) {
                $meta = ['type' => is_string($meta) ? $meta : 'text'];
            }
            $type = (string)($meta['type'] ?? 'text');
            if (!in_array($type, $allowedTypes, true)) {
                $type = 'text';
            }
            $fields[$name] = [
                'label' => (string)($meta['label'] ?? ucfirst(str_replace('_', ' ', $name))),
                'type' => $type,
                'required' => (bool)($meta['required'] ?? false),
                'translatable' => (bool)($meta['translatable'] ?? false),
                'list' => (bool)($meta['list'] ?? in_array($type, ['text', 'textarea', 'number', 'boolean', 'date'], true)),
                'searchable' => (bool)($meta['searchable'] ?? in_array($type, ['text', 'textarea', 'richtext', 'url', 'email'], true)),
                'readonly' => (bool)($meta['readonly'] ?? false),
                'options' => is_array($meta['options'] ?? null) ? $meta['options'] : [],
                'placeholder' => (string)($meta['placeholder'] ?? ''),
                'maxlength' => max(0, (int)($meta['maxlength'] ?? 0)),
            ];
        }
        return $fields;
    }
}
