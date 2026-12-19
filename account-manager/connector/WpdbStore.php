<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Wp;
use MundoMasculino\Identity\{Schema, Store, UniqueViolation};
/** Adaptador do motor para a conexão do próprio WordPress ($wpdb), com tabelas {prefixo}mmid_*. Só o conector conhece o WordPress; o motor não. */
final class WpdbStore implements Store {
    private string $px;
    public function __construct(private \wpdb $db) { $this->px = $db->prefix . 'mmid_'; }
    private function t(string $t): string { if (!in_array($t, Schema::TABLES, true)) throw new \InvalidArgumentException('tabela'); return $this->px . $t; }
    private function col(string $c): string { if (!preg_match('/^[a-z_]{1,32}$/', $c)) throw new \InvalidArgumentException('coluna'); return '`' . $c . '`'; }
    public function install(): void { foreach (Schema::ddl() as $t => $cols) $this->db->query('CREATE TABLE IF NOT EXISTS `' . $this->t($t) . "` ($cols) DEFAULT CHARSET=utf8mb4"); foreach (Schema::INDEXES as $t => $c) { $n = $this->px . "{$t}_{$c}"; if (!$this->db->get_var($this->db->prepare("SELECT COUNT(1) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s", $this->t($t), $n))) $this->db->query("CREATE INDEX `$n` ON `" . $this->t($t) . "` ($c)"); } }
    /** @param array<string,mixed> $w */ private function where(array $w): string { $o = []; foreach ($w as $k => $v) $o[] = $v === null ? $this->col($k) . ' IS NULL' : $this->db->prepare($this->col($k) . ' = %s', (string)$v); return $o ? ' WHERE ' . implode(' AND ', $o) : ''; }
    private function val(mixed $v): string { return $v === null ? 'NULL' : $this->db->prepare('%s', (string)$v); }
    private function run(string $sql): int { $this->db->suppress_errors(true); $r = $this->db->query($sql); $err = $this->db->last_error; $this->db->suppress_errors(false); if ($r === false) { $no = $this->db->dbh instanceof \mysqli ? (int)mysqli_errno($this->db->dbh) : 0; if ($no === 1062 || ($no === 0 && str_contains($err, 'Duplicate entry'))) throw new UniqueViolation('dup'); throw new \RuntimeException('Erro de banco do motor de identidade.'); } return (int)$r; }
    public function insert(string $table, array $row): void { $this->run('INSERT INTO `' . $this->t($table) . '` (' . implode(',', array_map([$this, 'col'], array_keys($row))) . ') VALUES (' . implode(',', array_map([$this, 'val'], array_values($row))) . ')'); }
    public function find(string $table, array $where): ?array { $r = $this->all($table, $where); return $r[0] ?? null; }
    public function all(string $table, array $where): array { $rows = $this->db->get_results('SELECT * FROM `' . $this->t($table) . '`' . $this->where($where), ARRAY_A); return is_array($rows) ? $rows : []; }
    public function update(string $table, array $where, array $set): int { $s = []; foreach ($set as $k => $v) $s[] = $this->col($k) . ' = ' . $this->val($v); return $this->run('UPDATE `' . $this->t($table) . '` SET ' . implode(',', $s) . $this->where($where)); }
    public function delete(string $table, array $where): int { return $this->run('DELETE FROM `' . $this->t($table) . '`' . $this->where($where)); }
    public function counter(string $key, int $now, int $window): int {
        $t = '`' . $this->t('rate') . '`'; $this->db->query('START TRANSACTION');
        try {
            $this->run("INSERT INTO $t (k,n,reset_at) VALUES (" . $this->val($key) . ",1," . ($now + $window) . ") ON DUPLICATE KEY UPDATE n = IF(reset_at <= $now, 1, n + 1), reset_at = IF(reset_at <= $now, " . ($now + $window) . ", reset_at)");
            $n = (int)$this->db->get_var($this->db->prepare("SELECT n FROM $t WHERE k = %s FOR UPDATE", $key)); $this->db->query('COMMIT'); return $n;
        } catch (\Throwable $e) { $this->db->query('ROLLBACK'); throw $e; }
    }
}
