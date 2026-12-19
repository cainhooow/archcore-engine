<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Adaptador em memória (testes). Igualdade estrita; null casa com null. */
final class MemoryStore implements Store {
    /** @var array<string,list<array<string,mixed>>> */ private array $t = [];
    private function hit(array $r, array $w): bool { foreach ($w as $k => $v) if (($r[$k] ?? null) !== $v) return false; return true; }
    private const UNIQUE = ['accounts' => [['id'], ['email']], 'sessions' => [['hash']], 'tokens' => [['hash']], 'links' => [['provider', 'external_id']], 'credentials' => [['account_id']], 'factors' => [['id']]];
    public function insert(string $table, array $row): void {
        foreach (self::UNIQUE[$table] ?? [] as $cols) { $w = []; foreach ($cols as $c) $w[$c] = $row[$c] ?? null; if ($this->find($table, $w)) throw new UniqueViolation($table); }
        $this->t[$table][] = $row;
    }
    public function counter(string $key, int $now, int $window): int {
        $r = $this->find('rate', ['k' => $key]);
        if (!$r || (int)$r['reset_at'] <= $now) { if ($r) $this->delete('rate', ['k' => $key]); $this->t['rate'][] = ['k' => $key, 'n' => 1, 'reset_at' => $now + $window]; return 1; }
        $this->update('rate', ['k' => $key], ['n' => (int)$r['n'] + 1]); return (int)$r['n'] + 1;
    }
    public function find(string $table, array $where): ?array { foreach ($this->t[$table] ?? [] as $r) if ($this->hit($r, $where)) return $r; return null; }
    public function all(string $table, array $where): array { return array_values(array_filter($this->t[$table] ?? [], fn($r) => $this->hit($r, $where))); }
    public function update(string $table, array $where, array $set): int { $n = 0; foreach ($this->t[$table] ?? [] as $i => $r) if ($this->hit($r, $where)) { $this->t[$table][$i] = $set + $r; $n++; } return $n; }
    public function delete(string $table, array $where): int { $n = 0; foreach ($this->t[$table] ?? [] as $i => $r) if ($this->hit($r, $where)) { unset($this->t[$table][$i]); $n++; } $this->t[$table] = array_values($this->t[$table] ?? []); return $n; }
}
