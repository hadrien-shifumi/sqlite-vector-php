<?php

declare(strict_types=1);

namespace SqliteVector;

use InvalidArgumentException;
use RuntimeException;
use SQLite3;

final class Client
{
    public function __construct(private readonly SQLite3 $db)
    {
    }

    public function version(): string
    {
        return (string) $this->db->querySingle('SELECT vector_version()');
    }

    public function backend(): string
    {
        return (string) $this->db->querySingle('SELECT vector_backend()');
    }

    public function init(string $table, string $column, array $options = []): void
    {
        $this->execute($this->tableFunctionSql('vector_init', $table, $column, $options));
    }

    public function quantize(string $table, string $column, array $options = []): void
    {
        $this->execute($this->tableFunctionSql('vector_quantize', $table, $column, $options));
    }

    public function preload(string $table, string $column): void
    {
        $this->execute(
            'SELECT vector_quantize_preload(' . self::literal($table) . ', ' . self::literal($column) . ')'
        );
    }

    public function scan(string $table, string $column, array $queryVector, ?int $k = null): array
    {
        $tableLiteral = self::literal($table);
        $columnLiteral = self::literal($column);
        $tableIdentifier = self::identifier($table);
        if ($k !== null && $k < 1) {
            throw new InvalidArgumentException('k must be a positive integer or null.');
        }

        $sql = 'SELECT e.*, v.distance AS distance FROM ' . $tableIdentifier . ' AS e '
            . 'JOIN vector_quantize_scan(' . $tableLiteral . ', ' . $columnLiteral . ', :query'
            . ($k === null ? '' : ', ' . $k) . ') AS v ON e.rowid = v.rowid '
            . 'ORDER BY v.distance';

        $stmt = $this->db->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException('Failed to prepare the scan query: ' . $this->db->lastErrorMsg());
        }
        $stmt->bindValue(':query', Vector::f32($queryVector), SQLITE3_BLOB);
        $result = $stmt->execute();
        if ($result === false) {
            throw new RuntimeException('Failed to execute the scan query: ' . $this->db->lastErrorMsg());
        }

        $rows = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function tableFunctionSql(string $function, string $table, string $column, array $options): string
    {
        $sql = 'SELECT ' . $function . '(' . self::literal($table) . ', ' . self::literal($column);
        $optionsSql = self::options($options);
        if ($optionsSql !== '') {
            $sql .= ", '" . $optionsSql . "'";
        }

        return $sql . ')';
    }

    private function execute(string $sql): void
    {
        if (!$this->db->exec($sql)) {
            throw new RuntimeException('Query failed: ' . $this->db->lastErrorMsg() . " [{$sql}]");
        }
    }

    private static function identifier(string $name): string
    {
        self::assertValidName($name);

        return '"' . $name . '"';
    }

    private static function literal(string $name): string
    {
        self::assertValidName($name);

        return "'" . $name . "'";
    }

    private static function assertValidName(string $name): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid SQL name: [{$name}].");
        }
    }

    private static function options(array $options): string
    {
        $parts = [];
        foreach ($options as $key => $value) {
            $key = (string) $key;
            $value = (string) $value;
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                throw new InvalidArgumentException("Invalid option name: [{$key}].");
            }
            if (preg_match('/^[A-Za-z0-9_.+-]+$/', $value) !== 1) {
                throw new InvalidArgumentException("Invalid option value: [{$value}].");
            }
            $parts[] = $key . '=' . $value;
        }

        return implode(',', $parts);
    }
}
