<?php

declare(strict_types=1);

namespace SqliteVector;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class Client
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function version(): string
    {
        return (string) $this->db->query('SELECT vector_version()')->fetchColumn();
    }

    public function backend(): string
    {
        return (string) $this->db->query('SELECT vector_backend()')->fetchColumn();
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
            throw new RuntimeException('Failed to prepare the scan query: ' . $this->errorMessage());
        }
        $stmt->bindValue(':query', Vector::f32($queryVector), PDO::PARAM_LOB);
        if (!$stmt->execute()) {
            throw new RuntimeException('Failed to execute the scan query: ' . implode(' ', $stmt->errorInfo()));
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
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
        if ($this->db->exec($sql) === false) {
            throw new RuntimeException('Query failed: ' . $this->errorMessage() . " [{$sql}]");
        }
    }

    private function errorMessage(): string
    {
        return implode(' ', $this->db->errorInfo());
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
