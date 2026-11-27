<?php
declare(strict_types=1);

namespace LabPress\Content;

use InvalidArgumentException;
use LabPress\I18n\Repository;
use PDO;
use RuntimeException;

/**
 * Generic repository over a declared content-type table.
 *
 * It only touches declared columns and never generates schema. Plugins create
 * their own tables through activation hooks/migrations.
 */
final class ContentRepository
{
    /**
     * @param array{page?:int,per_page?:int,order?:string,direction?:string,search?:string,filters?:array<string,mixed>,translate?:bool,locale?:string} $options
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
     */
    public static function paginate(string $typeKey, array $options = []): array
    {
        $type = self::type($typeKey);
        $page = max(1, (int)($options['page'] ?? 1));
        $perPage = max(1, min(100, (int)($options['per_page'] ?? $type->perPage())));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];
        self::applyFilters($type, $options['filters'] ?? [], $where, $params);
        $search = trim((string)($options['search'] ?? ''));
        if ($search !== '') {
            $parts = [];
            foreach ($type->searchableFields() as $field) {
                $parts[] = self::quote($field) . ' LIKE ?';
                $params[] = '%' . $search . '%';
            }
            if ($parts !== []) {
                $where[] = '(' . implode(' OR ', $parts) . ')';
            }
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $countStmt = self::db()->prepare('SELECT COUNT(*) FROM ' . self::quote($type->table()) . $whereSql);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $order = (string)($options['order'] ?? $type->idField());
        if ($order !== $type->idField() && !$type->hasField($order)) {
            $order = $type->idField();
        }
        $direction = strtoupper((string)($options['direction'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $columns = [self::quote($type->idField())];
        foreach ($type->fieldNames() as $field) {
            $columns[] = self::quote($field);
        }
        $sql = 'SELECT ' . implode(', ', $columns)
            . ' FROM ' . self::quote($type->table())
            . $whereSql
            . ' ORDER BY ' . self::quote($order) . ' ' . $direction
            . ' LIMIT ' . $perPage . ' OFFSET ' . $offset;
        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (($options['translate'] ?? true) !== false) {
            $items = self::translateRows($type, $items, $options['locale'] ?? null);
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * @param array{translate?:bool,locale?:string} $options
     * @return array<string,mixed>|null
     */
    public static function find(string $typeKey, int|string $id, array $options = []): ?array
    {
        $type = self::type($typeKey);
        $columns = [self::quote($type->idField())];
        foreach ($type->fieldNames() as $field) {
            $columns[] = self::quote($field);
        }
        $stmt = self::db()->prepare(
            'SELECT ' . implode(', ', $columns)
            . ' FROM ' . self::quote($type->table())
            . ' WHERE ' . self::quote($type->idField()) . ' = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        if (($options['translate'] ?? true) !== false) {
            $row = self::translateRows($type, [$row], $options['locale'] ?? null)[0];
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function create(string $typeKey, array $data): int
    {
        $type = self::type($typeKey);
        $values = self::writeValues($type, $data, true);
        if ($values === []) {
            throw new InvalidArgumentException('No content fields supplied.');
        }
        $columns = array_keys($values);
        $sql = 'INSERT INTO ' . self::quote($type->table())
            . ' (' . implode(', ', array_map([self::class, 'quote'], $columns)) . ') VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $stmt = self::db()->prepare($sql);
        $stmt->execute(array_values($values));
        return (int)self::db()->lastInsertId();
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function update(string $typeKey, int|string $id, array $data): bool
    {
        $type = self::type($typeKey);
        $values = self::writeValues($type, $data, false);
        if ($values === []) {
            return false;
        }
        $sets = [];
        foreach (array_keys($values) as $column) {
            $sets[] = self::quote($column) . ' = ?';
        }
        $params = array_values($values);
        $params[] = $id;
        $stmt = self::db()->prepare(
            'UPDATE ' . self::quote($type->table())
            . ' SET ' . implode(', ', $sets)
            . ' WHERE ' . self::quote($type->idField()) . ' = ?'
        );
        return $stmt->execute($params);
    }

    public static function delete(string $typeKey, int|string $id): bool
    {
        $type = self::type($typeKey);
        $stmt = self::db()->prepare(
            'DELETE FROM ' . self::quote($type->table()) . ' WHERE ' . self::quote($type->idField()) . ' = ?'
        );
        return $stmt->execute([$id]);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function translateRows(ContentType $type, array $rows, ?string $locale): array
    {
        $fields = $type->translatableFields();
        if ($fields === [] || $rows === []) {
            return $rows;
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (string)$row[$type->idField()];
        }
        Repository::prefetch($type->i18nEntity(), $ids, $fields, $locale);
        foreach ($rows as &$row) {
            foreach ($fields as $field) {
                $translated = Repository::get($type->i18nEntity(), (string)$row[$type->idField()], $field, $locale);
                if ($translated !== null) {
                    $row[$field] = $translated;
                }
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<int,string> $where
     * @param array<int,mixed> $params
     */
    private static function applyFilters(ContentType $type, array $filters, array &$where, array &$params): void
    {
        foreach ($filters as $field => $value) {
            if (!is_string($field) || !$type->hasField($field) || !is_scalar($value) || $value === '') {
                continue;
            }
            $where[] = self::quote($field) . ' = ?';
            $params[] = $value;
        }
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private static function writeValues(ContentType $type, array $data, bool $requireRequired): array
    {
        $values = [];
        foreach ($type->editableFields() as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = self::writeValue($type->field($field), $data[$field]);
            } elseif ($requireRequired && !empty($type->field($field)['required'])) {
                throw new InvalidArgumentException('Missing required field: ' . $field);
            }
        }
        foreach ($data as $field => $_) {
            if (!is_string($field) || $field === $type->idField()) {
                continue;
            }
            if ($type->hasField($field) && !in_array($field, $type->editableFields(), true)) {
                throw new InvalidArgumentException('Field is read-only: ' . $field);
            }
            if (!$type->hasField($field)) {
                throw new InvalidArgumentException('Unknown field: ' . $field);
            }
        }
        return $values;
    }

    /**
     * @param array<string,mixed> $meta
     */
    private static function writeValue(array $meta, mixed $value): mixed
    {
        $type = (string)($meta['type'] ?? 'text');
        if ($type === 'boolean') {
            return $value ? 1 : 0;
        }
        if ($type === 'number') {
            if (!is_numeric($value)) {
                throw new InvalidArgumentException('Field must be numeric.');
            }
            return $value + 0;
        }
        if (is_array($value) || is_object($value)) {
            throw new InvalidArgumentException('Field must be scalar.');
        }
        $string = (string)$value;
        $maxlength = (int)($meta['maxlength'] ?? 0);
        if ($maxlength > 0 && mb_strlen($string) > $maxlength) {
            throw new InvalidArgumentException('Field exceeds maxlength.');
        }
        return $string;
    }

    private static function type(string $key): ContentType
    {
        $type = ContentTypes::get($key);
        if ($type === null) {
            throw new RuntimeException('Unknown content type: ' . $key);
        }
        return $type;
    }

    private static function quote(string $identifier): string
    {
        return '`' . str_replace('`', '', $identifier) . '`';
    }

    private static function db(): PDO
    {
        $db = \LabPress::db();
        if (!$db instanceof PDO) {
            $db = lp_bootstrap_db();
        }
        return $db;
    }
}
