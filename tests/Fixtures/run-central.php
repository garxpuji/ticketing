<?php

/**
 * Runs one endpoint of docs/Central.php outside CodeIgniter, against a SQLite file.
 * Usage: php run-central.php <sqlite file> <method> <json body> [method arguments]
 * The MikroTik router answers without any session when ROUTER=up, and is unreachable otherwise.
 */
error_reporting(E_ALL & ~E_DEPRECATED);
define('BASEPATH', '/');
[, $database, $method, $body] = $argv;

class Rows
{
    public function __construct(private array $rows) {}
    public function result_array() { return $this->rows; }
    public function row_array() { return $this->rows[0] ?? null; }
}

class Database
{
    private array $wheres = [];
    private array $bindings = [];
    private string $limit = '';

    public function __construct(private PDO $pdo) {}

    public function where($key, $value)
    {
        $this->wheres[] = "$key = ?";
        $this->bindings[] = $value;
        return $this;
    }

    public function where_in($key, $values)
    {
        $this->wheres[] = "$key IN (" . implode(',', array_fill(0, count($values), '?')) . ')';
        array_push($this->bindings, ...$values);
        return $this;
    }

    public function like($key, $match, $side)
    {
        $this->wheres[] = "$key LIKE ?";
        $this->bindings[] = $side === 'after' ? "$match%" : "%$match%";
        return $this;
    }

    public function limit($count)
    {
        $this->limit = " LIMIT $count";
        return $this;
    }

    public function get($table)
    {
        return new Rows($this->run("SELECT * FROM $table", [])->fetchAll(PDO::FETCH_ASSOC));
    }

    public function get_where($table, $where)
    {
        foreach ($where as $key => $value) {
            $this->where($key, $value);
        }
        return $this->get($table);
    }

    public function insert($table, $data)
    {
        $sql = "INSERT INTO $table (" . implode(',', array_keys($data)) . ') VALUES (' . implode(',', array_fill(0, count($data), '?')) . ')';
        return (bool) $this->run($sql, array_values($data));
    }

    public function update($table, $data)
    {
        return (bool) $this->run("UPDATE $table SET " . implode(',', array_map(fn ($key) => "$key = ?", array_keys($data))), array_values($data));
    }

    public function insert_id() { return $this->pdo->lastInsertId(); }

    private function run($sql, $values)
    {
        $statement = $this->pdo->prepare($sql . ($this->wheres ? ' WHERE ' . implode(' AND ', $this->wheres) : '') . $this->limit);
        $statement->execute([...$values, ...$this->bindings]);
        [$this->wheres, $this->bindings, $this->limit] = [[], [], ''];
        return $statement;
    }
}

class Loader { public function database() {} }
class Config { public function load() { return true; } }
class Input { public $raw_input_stream; }
class Output
{
    public $code = 200;
    public $body = '';
    public function set_status_header($code) { $this->code = $code; return $this; }
    public function set_content_type() { return $this; }
    public function set_output($body) { $this->body = $body; return $this; }
}

class CI_Controller
{
    public $load, $db, $input, $output, $config;

    public function __construct()
    {
        $this->load = new Loader;
        $this->config = new Config;
        $this->input = new Input;
        $this->output = new Output;
        $this->input->raw_input_stream = $GLOBALS['body'];
        $this->db = new Database(new PDO('sqlite:' . $GLOBALS['database'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]));
    }
}

function config_item() { return 'rahasia'; }
$_SERVER['HTTP_X_API_KEY'] = 'rahasia';

define('APPPATH', '/');

class Mikweb
{
    public $timeout;
    public function connect() { return getenv('ROUTER') === 'up'; }
    public function comm() { return []; }
    public function disconnect() {}
}

require dirname(__DIR__, 2) . '/docs/Central.php';
$central = new Central;
$central->$method(...array_slice($argv, 4));
echo json_encode(['code' => $central->output->code, 'body' => json_decode($central->output->body, true)]);
