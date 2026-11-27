<?php
declare(strict_types=1);

namespace LabPress\Content;

/**
 * Normalized content type definition.
 *
 * A content type is a declaration plus a table. It deliberately does not own an
 * ORM: the generic repository only reads/writes declared columns.
 */
final class ContentType
{
    /**
     * @param array<string,mixed> $definition
     */
    public function __construct(
        private array $definition,
        private string $owner = ''
    ) {
    }

    public function key(): string
    {
        return (string)$this->definition['key'];
    }

    public function label(): string
    {
        return (string)($this->definition['label'] ?? $this->key());
    }

    public function table(): string
    {
        return (string)$this->definition['table'];
    }

    public function idField(): string
    {
        return (string)($this->definition['id_field'] ?? 'id');
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public function fields(): array
    {
        return $this->definition['fields'];
    }

    /**
     * @return array<string,mixed>
     */
    public function field(string $name): array
    {
        return $this->definition['fields'][$name] ?? [];
    }

    public function hasField(string $name): bool
    {
        return isset($this->definition['fields'][$name]);
    }

    /**
     * @return array<int,string>
     */
    public function fieldNames(): array
    {
        return array_keys($this->definition['fields']);
    }

    /**
     * @return array<int,string>
     */
    public function editableFields(): array
    {
        $names = [];
        foreach ($this->definition['fields'] as $name => $meta) {
            if (empty($meta['readonly'])) {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * @return array<int,string>
     */
    public function listFields(): array
    {
        $names = [];
        foreach ($this->definition['fields'] as $name => $meta) {
            if (!empty($meta['list'])) {
                $names[] = $name;
            }
        }
        return $names === [] ? $this->editableFields() : $names;
    }

    /**
     * @return array<int,string>
     */
    public function searchableFields(): array
    {
        $names = [];
        foreach ($this->definition['fields'] as $name => $meta) {
            if (!empty($meta['searchable'])) {
                $names[] = $name;
            }
        }
        if ($names !== []) {
            return $names;
        }
        foreach ($this->definition['fields'] as $name => $meta) {
            if (empty($meta['readonly']) && in_array((string)($meta['type'] ?? 'text'), ['text', 'textarea', 'richtext', 'url', 'email'], true)) {
                $names[] = $name;
            }
        }
        return array_slice($names, 0, 4);
    }

    /**
     * @return array<int,string>
     */
    public function translatableFields(): array
    {
        $names = [];
        foreach ($this->definition['fields'] as $name => $meta) {
            if (!empty($meta['translatable'])) {
                $names[] = $name;
            }
        }
        return $names;
    }

    public function isTranslatable(string $field): bool
    {
        return !empty($this->definition['fields'][$field]['translatable']);
    }

    public function adminEnabled(): bool
    {
        return (bool)($this->definition['admin']['enabled'] ?? true);
    }

    public function adminTitle(): string
    {
        return (string)($this->definition['admin']['title'] ?? $this->label());
    }

    public function adminPermission(): string
    {
        return (string)($this->definition['admin']['permission'] ?? 'all');
    }

    public function adminPage(): string
    {
        return (string)($this->definition['admin']['page'] ?? ('content-' . $this->key()));
    }

    public function apiEnabled(): bool
    {
        return (bool)($this->definition['api']['enabled'] ?? true);
    }

    public function apiPublic(): bool
    {
        return (bool)($this->definition['api']['public'] ?? true);
    }

    public function apiPermission(): string
    {
        return (string)($this->definition['api']['permission'] ?? 'all');
    }

    public function i18nEntity(): string
    {
        return (string)($this->definition['i18n']['entity'] ?? $this->key());
    }

    public function perPage(): int
    {
        return max(1, min(100, (int)($this->definition['list']['per_page'] ?? 10)));
    }

    public function owner(): string
    {
        return $this->owner;
    }

    /**
     * @return array<string,mixed>
     */
    public function definition(): array
    {
        return $this->definition;
    }
}
