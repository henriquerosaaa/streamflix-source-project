<?php
/**
 * ============================================================
 * JSON DB — armazenamento em arquivo com interface estilo PDO
 * ============================================================
 * Fallback usado quando a extensão pdo_sqlite/SQLite3 não está
 * disponível no PHP. Implementa apenas a superfície usada pelo
 * projeto (prepare/execute/fetch/fetchAll/lastInsertId/exec),
 * persistindo cada tabela como arquivo JSON em database/store/.
 *
 * Comporta-se como um mini banco: suporta SELECT/INSERT/UPDATE/
 * DELETE simples com binds "?" e preserva os campos do schema SQL.
 */

declare(strict_types=1);

class JsonDb
{
    private string $dir;
    private ?int $lastInsertId = null;

    public function __construct(string $dir)
    {
        $this->dir = rtrim($dir, '/');
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
    }

    /* ---------- Persistência ---------- */

    private function tableFile(string $table): string
    {
        return $this->dir . '/' . preg_replace('/[^a-z_]/', '', strtolower($table)) . '.json';
    }

    private function readTable(string $table): array
    {
        $file = $this->tableFile($table);
        if (!file_exists($file)) {
            return [];
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private function writeTable(string $table, array $rows): void
    {
        file_put_contents(
            $this->tableFile($table),
            json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    private function nextId(string $table): int
    {
        $max = 0;
        foreach ($this->readTable($table) as $row) {
            if (isset($row['id']) && (int)$row['id'] > $max) {
                $max = (int)$row['id'];
            }
        }
        return $max + 1;
    }

    /* ---------- Interface estilo PDO ---------- */

    /**
     * Executa uma instrução sem retorno de dados.
     * No fallback o schema é implícito, então retorna sempre true.
     */
    public function exec(string $sql): bool
    {
        return true;
    }

    public function lastInsertId(): int
    {
        return (int)($this->lastInsertId ?? 0);
    }

    public function prepare(string $sql): JsonStatement
    {
        return new JsonStatement($this, $sql);
    }

    /* ---------- Operações internas (usadas por JsonStatement) ---------- */

    public function doInsert(string $table, array $data): void
    {
        $rows = $this->readTable($table);
        $id = $this->nextId($table);
        $data['id'] = $id;

        // Defaults compatíveis com o schema SQL
        if ($table === 'users' && !isset($data['created_at'])) {
            $data['created_at'] = gmdate('Y-m-d H:i:s');
        }
        if ($table === 'favorites' && !isset($data['created_at'])) {
            $data['created_at'] = gmdate('Y-m-d H:i:s');
        }
        if ($table === 'history' && !isset($data['watched_at'])) {
            $data['watched_at'] = gmdate('Y-m-d H:i:s');
        }

        $rows[] = $data;
        $this->writeTable($table, $rows);
        $this->lastInsertId = $id;
    }

    public function doUpdate(string $table, array $set, array $where): void
    {
        $rows = $this->readTable($table);
        foreach ($rows as $key => $row) {
            if ($this->matches($row, $where)) {
                foreach ($set as $col => $val) {
                    $rows[$key][$col] = $val;
                }
            }
        }
        $this->writeTable($table, $rows);
    }

    public function doDelete(string $table, array $where): void
    {
        $rows = $this->readTable($table);
        $kept = [];
        foreach ($rows as $row) {
            if (!$this->matches($row, $where)) {
                $kept[] = $row;
            }
        }
        $this->writeTable($table, $kept);
    }

    /**
     * Mantém apenas os N registros mais recentes de uma tabela,
     * usada pelo "DELETE ... WHERE id NOT IN (SELECT ... LIMIT n)".
     */
    public function keepRecent(string $table, array $where, string $orderBy, string $orderDir, int $limit): void
    {
        $rows = $this->readTable($table);
        $filtered = [];
        foreach ($rows as $row) {
            if ($this->matches($row, $where)) {
                $filtered[] = $row;
            }
        }

        // Ordena por ordem inversa para preservar os mais recentes
        usort($filtered, function ($a, $b) use ($orderBy, $orderDir) {
            $va = (string)($a[$orderBy] ?? '');
            $vb = (string)($b[$orderBy] ?? '');
            $cmp = strcmp($va, $vb);
            return $orderDir === 'DESC' ? -$cmp : $cmp;
        });

        $keepIds = [];
        foreach (array_slice($filtered, 0, $limit) as $row) {
            $keepIds[] = (int)$row['id'];
        }

        $kept = [];
        foreach ($rows as $row) {
            // Remove registros que correspondem ao filtro mas não estão na lista de manter
            $isTarget = $this->matches($row, $where);
            if ($isTarget && !in_array((int)$row['id'], $keepIds, true)) {
                continue;
            }
            $kept[] = $row;
        }
        $this->writeTable($table, $kept);
    }

    public function select(string $table, ?array $where, array $orderBy, array $limit): array
    {
        $rows = $this->readTable($table);

        $filtered = [];
        foreach ($rows as $row) {
            if ($where === null || $this->matches($row, $where)) {
                $filtered[] = $row;
            }
        }

        if ($orderBy) {
            [$col, $dir] = $orderBy;
            usort($filtered, function ($a, $b) use ($col, $dir) {
                $va = (string)($a[$col] ?? '');
                $vb = (string)($b[$col] ?? '');
                $cmp = strcmp($va, $vb);
                return $dir === 'DESC' ? -$cmp : $cmp;
            });
        }

        if ($limit) {
            $filtered = array_slice($filtered, $limit[0], $limit[1]);
        }

        return $filtered;
    }

    /* ---------- Helpers ---------- */

    /**
     * Verifica se uma linha atende às condições WHERE.
     */
    public function matches(array $row, array $conditions): bool
    {
        foreach ($conditions as [$column, $operator, $value]) {
            $actual = $row[$column] ?? null;

            if ($operator === 'IS') {
                if ($value === null && $actual !== null) return false;
                if ($value !== null && $actual !== $value) return false;
                continue;
            }

            if ($operator === '=' && (string)$actual !== (string)$value) {
                return false;
            }
        }
        return true;
    }
}

/**
 * Statement preparado — aceita binds "?" e gerencia cursor de leitura.
 */
class JsonStatement
{
    private JsonDb $db;
    private string $sql;
    private array $params = [];
    private array $results = [];
    private int $cursor = 0;
    private bool $executed = false;

    public function __construct(JsonDb $db, string $sql)
    {
        $this->db = $db;
        $this->sql = $sql;
    }

    public function execute(array $params = []): bool
    {
        $this->params = $params;
        $this->results = $this->runQuery();
        $this->cursor = 0;
        $this->executed = true;
        return true;
    }

    public function fetch(): ?array
    {
        if (!$this->executed) {
            $this->execute();
        }
        if ($this->cursor >= count($this->results)) {
            return null;
        }
        return $this->results[$this->cursor++];
    }

    public function fetchAll(): array
    {
        if (!$this->executed) {
            $this->execute();
        }
        return $this->results;
    }

    /* ---------- Interpretador SQL mínimo ---------- */

    private function runQuery(): array
    {
        $sql = trim($this->sql);
        $upper = strtoupper($sql);

        // INSERT INTO tabela (col1, col2) VALUES (?, ?)
        if (strpos($upper, 'INSERT INTO') === 0) {
            $this->handleInsert($sql);
            return [];
        }

        // UPDATE tabela SET col = valor WHERE ...
        if (strpos($upper, 'UPDATE') === 0) {
            $this->handleUpdate($sql);
            return [];
        }

        // DELETE FROM tabela WHERE ... (com caso especial keepRecent)
        if (strpos($upper, 'DELETE FROM') === 0) {
            $this->handleDelete($sql);
            return [];
        }

        // SELECT ...
        return $this->handleSelect($sql);
    }

    private function handleInsert(string $sql): void
    {
        // Extrai nome da tabela
        preg_match('/INSERT INTO\s+(\w+)/i', $sql, $m);
        $table = $m[1] ?? '';

        // Extrai colunas
        preg_match('/\(([^)]+)\)\s*VALUES/i', $sql, $mCols);
        if (!$mCols) {
            return;
        }
        $cols = array_map('trim', explode(',', $mCols[1]));

        $data = [];
        $paramIndex = 0;
        foreach ($cols as $col) {
            $col = trim($col, "`\"' ");
            $data[$col] = $this->params[$paramIndex] ?? null;
            $paramIndex++;
        }

        $this->db->doInsert($table, $data);
    }

    private function handleUpdate(string $sql): void
    {
        // UPDATE tabela SET col = X [, col2 = Y] WHERE ...
        preg_match('/UPDATE\s+(\w+)\s+SET\s+(.+?)(?:\s+WHERE\s+(.+))?$/is', $sql, $m);
        $table = $m[1] ?? '';
        $setClause = $m[2] ?? '';
        $whereClause = $m[3] ?? '';

        // Parseia SET: pares col = expr
        set_error_handler(function () { return true; });
        $set = [];
        foreach (explode(',', $setClause) as $pair) {
            if (preg_match('/^\s*(\w+)\s*=\s*(.+?)\s*$/i', $pair, $pm)) {
                $expr = trim($pm[2]);
                if (preg_match('/^datetime\(\'now\'\)$/i', $expr)) {
                    $set[$pm[1]] = gmdate('Y-m-d H:i:s');
                } elseif ($expr === '?') {
                    $set[$pm[1]] = array_shift($this->params);
                } else {
                    $set[$pm[1]] = trim($expr, "'\"");
                }
            }
        }
        restore_error_handler();

        $where = $this->parseWhere($whereClause);
        $this->db->doUpdate($table, $set, $where);
    }

    private function handleDelete(string $sql): void
    {
        // Caso especial: DELETE ... WHERE id NOT IN (SELECT ... LIMIT n) AND ...
        if (preg_match('/DELETE FROM\s+(\w+).*?id NOT IN\s*\(SELECT\s+id\s+FROM\s+(\w+).*?ORDER BY\s+(\w+)\s+(ASC|DESC).*?LIMIT\s+(\d+)\)\s+AND\s+(.+)$/is', $sql, $m)) {
            $table = $m[1];
            $whereClause = $m[6];
            $where = $this->parseWhere($whereClause);
            $this->db->keepRecent($table, $where, $m[3], $m[4], (int)$m[5]);
            return;
        }

        preg_match('/DELETE FROM\s+(\w+)(?:\s+WHERE\s+(.+))?$/is', $sql, $m);
        $table = $m[1] ?? '';
        $where = $this->parseWhere($m[2] ?? '');
        if (empty($where)) {
            // Sem WHERE: limpa a tabela
            $this->db->keepRecent($table, [], 'id', 'DESC', 0);
            return;
        }
        $this->db->doDelete($table, $where);
    }

    private function handleSelect(string $sql): array
    {
        // SELECT ... FROM tabela [WHERE ...] [ORDER BY col DIR] [LIMIT n]
        preg_match('/SELECT\s+(.+?)\s+FROM\s+(\w+)(?:\s+WHERE\s+(.+?))?(?:\s+ORDER BY\s+(.+?))?(?:\s+LIMIT\s+(\d+))?$/is', $sql, $m);
        $selectExpr = trim($m[1] ?? '*');
        $table = $m[2] ?? '';
        $whereClause = $m[3] ?? '';
        $orderClause = $m[4] ?? '';
        $limit = (int)($m[5] ?? 0);

        $where = $whereClause !== '' ? $this->parseWhere($whereClause) : [];

        // ORDER BY
        $orderBy = [];
        if ($orderClause !== '') {
            if (preg_match('/^(\w+)\s+(ASC|DESC)$/i', trim($orderClause), $om)) {
                $orderBy = [$om[1], $om[2]];
            } elseif (preg_match('/^(\w+)$/i', trim($orderClause), $om)) {
                $orderBy = [$om[1], 'ASC'];
            }
        }

        $limitPair = $limit > 0 ? [0, $limit] : [];

        $rows = $this->db->select($table, $where !== [] ? $where : null, $orderBy, $limitPair);

        // COUNT(*) AS total
        if (preg_match('/COUNT\(\*\)\s+AS\s+(\w+)/i', $selectExpr, $cm)) {
            return [[$cm[1] => count($rows)]];
        }

        if ($selectExpr === '*') {
            return $rows;
        }

        // Projeção de colunas específicas (mantém também id para chaves)
        $columns = array_map(function ($c) {
            return trim($c, "`\"' ");
        }, explode(',', $selectExpr));

        $result = [];
        foreach ($rows as $row) {
            $out = [];
            foreach ($columns as $col) {
                if (isset($row[$col])) {
                    $out[$col] = $row[$col];
                }
            }
            $result[] = $out;
        }
        return $result;
    }

    /**
     * Transforma cláusula WHERE em lista de condições [coluna, operador, valor].
     * Suporta "col = ?" e "col IS ?" encadeados por AND.
     */
    private function parseWhere(string $clause): array
    {
        $conditions = [];

        // Separa por AND fora de parênteses (as subqueries não são usadas aqui)
        $parts = preg_split('/\s+AND\s+/i', trim($clause));
        foreach ($parts as $part) {
            if (preg_match('/^\s*(\w+)\s*(=|IS)\s*\?\s*$/i', $part, $m)) {
                $conditions[] = [$m[1], strtoupper($m[2]), array_shift($this->params)];
            }
        }

        return $conditions;
    }
}
