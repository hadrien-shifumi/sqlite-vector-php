<?php

use SqliteVector\Client;

beforeEach(function () {
    $this->db = new class extends PDO {
        public array $log = [];

        public function __construct()
        {
        }

        public function exec(string $statement): int|false
        {
            $this->log[] = $statement;
            return 0;
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $this->log[] = $query;

            return new class extends PDOStatement {
                public function __construct()
                {
                }

                public function fetchColumn(int $column = 0): mixed
                {
                    return '1.2.0';
                }
            };
        }
    };
    $this->client = new Client($this->db);
});

it('returns the extension version', function () {
    expect($this->client->version())->toBe('1.2.0');
    expect($this->db->log)->toBe(['SELECT vector_version()']);
});

it('returns the simd backend', function () {
    $this->client->backend();
    expect($this->db->log)->toBe(['SELECT vector_backend()']);
});

it('initializes a vector column with options', function () {
    $this->client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    expect($this->db->log)->toBe(["SELECT vector_init('images', 'embedding', 'type=FLOAT32,dimension=4')"]);
});

it('initializes a vector column without options', function () {
    $this->client->init('images', 'embedding');
    expect($this->db->log)->toBe(["SELECT vector_init('images', 'embedding')"]);
});

it('quantizes a column without options', function () {
    $this->client->quantize('images', 'embedding');
    expect($this->db->log)->toBe(["SELECT vector_quantize('images', 'embedding')"]);
});

it('quantizes a column with options', function () {
    $this->client->quantize('images', 'embedding', ['qtype' => 'TURBO', 'qbits' => 4]);
    expect($this->db->log)->toBe(["SELECT vector_quantize('images', 'embedding', 'qtype=TURBO,qbits=4')"]);
});

it('preloads quantized vectors', function () {
    $this->client->preload('images', 'embedding');
    expect($this->db->log)->toBe(["SELECT vector_quantize_preload('images', 'embedding')"]);
});

it('rejects an invalid table identifier', function () {
    $this->client->init('images; DROP TABLE users', 'embedding');
})->throws(InvalidArgumentException::class);

it('rejects an invalid column identifier', function () {
    $this->client->init('images', 'embedding" OR "1"="1');
})->throws(InvalidArgumentException::class);

it('rejects invalid option names', function () {
    $this->client->init('images', 'embedding', ['type; DROP' => 'FLOAT32']);
})->throws(InvalidArgumentException::class);

it('rejects invalid option values', function () {
    $this->client->init('images', 'embedding', ['dimension' => '4); DROP TABLE users--']);
})->throws(InvalidArgumentException::class);

it('rejects a non-positive k on scan', function () {
    $this->client->scan('images', 'embedding', [1.0, 0.0], 0);
})->throws(InvalidArgumentException::class);

it('rejects a negative k on scan', function () {
    $this->client->scan('images', 'embedding', [1.0, 0.0], -3);
})->throws(InvalidArgumentException::class);

it('rejects an invalid identifier on scan', function () {
    $this->client->scan('images; --', 'embedding', [1.0]);
})->throws(InvalidArgumentException::class);
