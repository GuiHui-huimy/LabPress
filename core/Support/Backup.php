<?php
declare(strict_types=1);

namespace LabPress\Support;

use PDO;
use RuntimeException;

/**
 * Portable logical backup for the configured database.
 */
final class Backup
{
    /**
     * @return array{file:string,tables:int,bytes:int}
     */
    public static function run(int $keep = 7): array
    {
        global $pdo;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('Database connection is not available.');
        }
        $dir = defined('LABPRESS_STORAGE') ? LABPRESS_STORAGE . '/backups' : sys_get_temp_dir() . '/labpress-backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $deny = $dir . '/.htaccess';
        if (!is_file($deny)) {
            file_put_contents($deny, "Require all denied\n");
        }

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $sql = "-- LabPress database backup\n-- generated: " . date('c') . "\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach ($tables as $table) {
            $table = (string)$table;
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_ASSOC);
            $sql .= "\nDROP TABLE IF EXISTS `" . str_replace('`', '``', $table) . "`;\n";
            $sql .= (string)($create['Create Table'] ?? '') . ";\n";
            $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                $columns = array_keys($row);
                $values = [];
                foreach ($row as $value) {
                    $values[] = $value === null ? 'NULL' : $pdo->quote((string)$value);
                }
                $sql .= 'INSERT INTO `' . str_replace('`', '``', $table) . '` (`'
                    . implode('`, `', $columns) . '`) VALUES (' . implode(', ', $values) . ");\n";
            }
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        $base = $dir . '/labpress-' . date('Ymd-His');
        if (function_exists('gzencode')) {
            $file = $base . '.sql.gz';
            file_put_contents($file, gzencode($sql, 6));
        } else {
            $file = $base . '.sql';
            file_put_contents($file, $sql);
        }

        $files = glob($dir . '/labpress-*.sql*') ?: [];
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        foreach (array_slice($files, max(1, $keep)) as $old) {
            @unlink($old);
        }

        return ['file' => basename($file), 'tables' => count($tables), 'bytes' => (int)filesize($file)];
    }
}
