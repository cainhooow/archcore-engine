<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Esquema único das tabelas do motor (MariaDB/SQLite). Compartilhado pelos adaptadores PDO e wpdb. */
final class Schema {
    public const TABLES = ['accounts', 'credentials', 'tokens', 'sessions', 'audit', 'links', 'rate', 'factors'];
    public const INDEXES = ['accounts' => 'email', 'sessions' => 'account_id', 'tokens' => 'account_id', 'audit' => 'account_id', 'factors' => 'account_id'];
    /** @return array<string,string> tabela => definição das colunas */
    public static function ddl(): array {
        $id = 'VARCHAR(64) NOT NULL'; $txt = 'TEXT'; $int = 'BIGINT';
        return [
            'accounts' => "id $id PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, status VARCHAR(16) NOT NULL, email_verified_at $int NULL, roles VARCHAR(190) NOT NULL, profile $txt, created_at $int NOT NULL, authority VARCHAR(12) NOT NULL DEFAULT 'engine', email_trust VARCHAR(10) NOT NULL DEFAULT 'verified', batch VARCHAR(64) NULL, pending_deletion_at $int NULL",
            'credentials' => "account_id $id PRIMARY KEY, hash VARCHAR(255) NOT NULL, legacy_hash VARCHAR(255) NULL, updated_at $int NOT NULL",
            'tokens' => "hash $id PRIMARY KEY, type VARCHAR(24) NOT NULL, account_id $id, expires_at $int NOT NULL, used_at $int NULL",
            'sessions' => "id $id PRIMARY KEY, hash VARCHAR(64) NOT NULL UNIQUE, account_id $id, created_at $int NOT NULL, seen_at $int NOT NULL, auth_at $int NOT NULL DEFAULT 0, expires_at $int NOT NULL DEFAULT 0, ua VARCHAR(200), amr VARCHAR(40) NULL, revoked_at $int NULL",
            'audit' => "id $id PRIMARY KEY, account_id VARCHAR(64) NULL, event VARCHAR(48) NOT NULL, ip_hash VARCHAR(64), data $txt, at $int NOT NULL",
            'links' => "account_id $id, provider VARCHAR(32) NOT NULL, external_id VARCHAR(190) NOT NULL, PRIMARY KEY (provider, external_id)",
            'factors' => "id $id PRIMARY KEY, account_id $id NOT NULL, type VARCHAR(16) NOT NULL, label VARCHAR(80), secret $txt, enabled_at $int NULL, last_step $int NOT NULL DEFAULT 0, created_at $int NOT NULL, used_at $int NULL",
            'rate' => "k VARCHAR(64) NOT NULL PRIMARY KEY, n INT NOT NULL, reset_at $int NOT NULL",
        ];
    }
}
