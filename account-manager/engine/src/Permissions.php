<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Papéis do lado do cliente. Equipe e administradores do WordPress NÃO entram aqui (ficam com WordPress + ArchPanel). */
final class Permissions {
    public const RANK = ['customer' => 0, 'account_support' => 1, 'account_admin' => 2, 'owner' => 3];
    private const CAPS = [
        'customer' => ['account.read.self', 'account.update.self', 'session.manage.self', 'privacy.export.self', 'privacy.erase.self', 'mfa.manage.self'],
        'account_support' => ['accounts.read', 'audit.read', 'sessions.revoke.any'],
        'account_admin' => ['accounts.read', 'audit.read', 'sessions.revoke.any', 'accounts.suspend', 'accounts.reactivate', 'roles.assign'],
        'owner' => ['accounts.read', 'audit.read', 'sessions.revoke.any', 'accounts.suspend', 'accounts.reactivate', 'roles.assign', 'accounts.erase'],
    ];
    /** @return list<string> */ public static function roles(string $csv): array { return array_values(array_filter(array_map('trim', explode(',', $csv)), fn($r) => isset(self::RANK[$r]))); }
    public static function rank(string $csv): int { $m = 0; foreach (self::roles($csv) as $r) $m = max($m, self::RANK[$r]); return $m; }
    public static function can(string $rolesCsv, string $cap): bool { foreach (self::roles($rolesCsv) as $r) if (in_array($cap, self::CAPS[$r], true)) return true; return false; }
    /** Atribuição de papel: sem autoelevação, só acima do alvo e abaixo (ou igual, para owner) do próprio ator, apenas papéis conhecidos. */
    public static function canAssign(string $actorRoles, string $actorId, string $targetRoles, string $targetId, string $newRole): bool {
        if (!isset(self::RANK[$newRole]) || $actorId === $targetId || !self::can($actorRoles, 'roles.assign')) return false;
        $a = self::rank($actorRoles); $t = self::rank($targetRoles); $n = self::RANK[$newRole];
        return $a > $t && $a > $n;
    }
}
