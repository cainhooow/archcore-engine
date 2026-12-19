<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Adaptador PDO (MariaDB em produção, SQLite nos testes). Tabelas próprias com prefixo, sem tocar nas tabelas do WordPress. */
final class PdoStore implements Store {
    public function __construct(private \PDO $db, private string $prefix = 'mmid_') { $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION); }
    private function t(string $table): string { if (!in_array($table, Schema::TABLES, true)) throw new \InvalidArgumentException('tabela'); return $this->prefix . $table; }
    private function col(string $c): string { if (!preg_match('/^[a-z_]{1,32}$/', $c)) throw new \InvalidArgumentException('coluna'); return $c; }
    public function install(): void {
        foreach (Schema::ddl() as $t => $cols) $this->db->exec('CREATE TABLE IF NOT EXISTS ' . $this->t($t) . " ($cols)");
        foreach (Schema::INDEXES as $t => $c) { try { $this->db->exec('CREATE INDEX ' . $this->prefix . "{$t}_{$c} ON " . $this->t($t) . " ($c)"); } catch (\PDOException $e) { /* já existe */ } }
    }
    private function where(array $w, array &$p, string $px = 'w'): string {
        $o = []; foreach ($w as $k => $v) { $k = $this->col($k); if ($v === null) $o[] = "$k IS NULL"; else { $o[] = "$k = :$px$k"; $p[":$px$k"] = $v; } } return $o ? ' WHERE ' . implode(' AND ', $o) : '';
    }
    public function insert(string $table, array $row): void { try { $this->doInsert($table, $row); } catch (\PDOException $e) { $drv = (int)($e->errorInfo[1] ?? 0); if ($drv === 1062 || ($drv === 19 && str_contains($e->getMessage(), 'UNIQUE')) || $drv === 2067 || $drv === 1555) throw new UniqueViolation($table, 0, $e); throw $e; } }
    private function doInsert(string $table, array $row): void { $c = array_map([$this, 'col'], array_keys($row)); $st = $this->db->prepare('INSERT INTO ' . $this->t($table) . ' (' . implode(',', $c) . ') VALUES (' . implode(',', array_map(fn($x) => ":$x", $c)) . ')'); $st->execute(array_combine(array_map(fn($x) => ":$x", $c), array_values($row))); }
    public function find(string $table, array $where): ?array { $r = $this->all($table, $where); return $r[0] ?? null; }
    public function all(string $table, array $where): array { $p = []; $st = $this->db->prepare('SELECT * FROM ' . $this->t($table) . $this->where($where, $p)); $st->execute($p); return array_map(fn($r) => array_map(fn($v) => is_numeric($v) && !is_string($v) ? $v : $v, $r), $st->fetchAll(\PDO::FETCH_ASSOC)); }
    public function update(string $table, array $where, array $set): int { $p = []; $s = []; foreach ($set as $k => $v) { $k = $this->col($k); $s[] = "$k = :s$k"; $p[":s$k"] = $v; } $st = $this->db->prepare('UPDATE ' . $this->t($table) . ' SET ' . implode(',', $s) . $this->where($where, $p)); $st->execute($p); return $st->rowCount(); }
    public function delete(string $table, array $where): int { $p = []; $st = $this->db->prepare('DELETE FROM ' . $this->t($table) . $this->where($where, $p)); $st->execute($p); return $st->rowCount(); }
    public function counter(string $key, int $now, int $window): int {
        $t = $this->t('rate'); $mysql = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'; $own = !$this->db->inTransaction(); if ($own) $this->db->beginTransaction();
        try {
            $up = $mysql ? "INSERT INTO $t (k,n,reset_at) VALUES (:k,1,:r) ON DUPLICATE KEY UPDATE n = IF(reset_at <= :now, 1, n + 1), reset_at = IF(reset_at <= :now2, :r2, reset_at)"
                         : "INSERT INTO $t (k,n,reset_at) VALUES (:k,1,:r) ON CONFLICT(k) DO UPDATE SET n = CASE WHEN reset_at <= :now THEN 1 ELSE n + 1 END, reset_at = CASE WHEN reset_at <= :now2 THEN :r2 ELSE reset_at END";
            $st = $this->db->prepare($up); $st->execute([':k' => $key, ':r' => $now + $window, ':now' => $now, ':now2' => $now, ':r2' => $now + $window]);
            $q = $this->db->prepare("SELECT n FROM $t WHERE k = :k" . ($mysql ? ' FOR UPDATE' : '')); $q->execute([':k' => $key]); $n = (int)$q->fetchColumn();
            if ($own) $this->db->commit(); return $n;
        } catch (\Throwable $e) { if ($own && $this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
}
