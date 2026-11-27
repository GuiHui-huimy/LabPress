<?php
declare(strict_types=1);

namespace LabPress\Service;

use LabPress\Contracts\SearchInterface;
use PDO;
use Throwable;

/**
 * Default SQL search over the built-in content tables.
 *
 * This is intentionally small and dependency-free. It is not a relevance
 * engine; replacing this service is the supported way to add one.
 */
final class CoreSearch implements SearchInterface
{
    public function search(string $query, int $limit = 20, ?string $locale = null): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $db = $this->db();
        if (!$db instanceof PDO) {
            return [];
        }

        $results = [];
        $this->collect(
            $results,
            $db,
            'news',
            'SELECT id, title, summary AS snippet FROM news WHERE title LIKE ? OR summary LIKE ? ORDER BY date DESC LIMIT ' . $limit,
            [$like, $like],
            static fn(array $row): string => 'news-detail.php?id=' . (int)$row['id'],
            static fn(array $row): string => (string)$row['snippet'],
            $query
        );
        $this->collect(
            $results,
            $db,
            'project',
            'SELECT id, title, summary AS snippet FROM projects WHERE title LIKE ? OR summary LIKE ? ORDER BY sort_order ASC, id DESC LIMIT ' . $limit,
            [$like, $like],
            static fn(array $row): string => 'project-detail.php?id=' . (int)$row['id'],
            static fn(array $row): string => (string)$row['snippet'],
            $query
        );
        $this->collect(
            $results,
            $db,
            'publication',
            'SELECT id, title, journal AS snippet FROM publications WHERE title LIKE ? OR authors LIKE ? OR journal LIKE ? ORDER BY sort_order ASC, id DESC LIMIT ' . $limit,
            [$like, $like, $like],
            static fn(array $row): string => 'publications.php',
            static fn(array $row): string => (string)$row['snippet'],
            $query
        );
        $this->collect(
            $results,
            $db,
            'tool',
            'SELECT id, name AS title, description AS snippet FROM tools WHERE name LIKE ? OR description LIKE ? ORDER BY sort_order ASC, id DESC LIMIT ' . $limit,
            [$like, $like],
            static fn(array $row): string => 'tool-detail.php?name=' . rawurlencode((string)$row['title']),
            static fn(array $row): string => (string)$row['snippet'],
            $query
        );

        usort($results, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            return strcasecmp($a['title'], $b['title']);
        });
        return array_slice($results, 0, $limit);
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param array<int,string> $params
     * @param callable(array<string,mixed>):string $url
     * @param callable(array<string,mixed>):string $snippet
     */
    private function collect(
        array &$results,
        PDO $db,
        string $type,
        string $sql,
        array $params,
        callable $url,
        callable $snippet,
        string $query
    ): void {
        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $title = (string)($row['title'] ?? '');
                $results[] = [
                    'type' => $type,
                    'id' => (int)($row['id'] ?? 0),
                    'title' => $title,
                    'snippet' => $snippet($row),
                    'url' => $url($row),
                    'score' => mb_stripos($title, $query) !== false ? 2 : 1,
                ];
            }
        } catch (Throwable) {
            // Missing tables during early install must not break the site.
        }
    }

    private function db(): ?PDO
    {
        global $pdo;
        return $pdo instanceof PDO ? $pdo : null;
    }
}
