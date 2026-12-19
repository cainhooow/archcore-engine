<?php
declare(strict_types=1);
namespace MundoMasculino\Identity;
/** Campos de perfil extensíveis e declarativos: tipo, obrigatoriedade, limite, padrão e se é dado pessoal. Chaves desconhecidas são recusadas. */
final class ProfileSchema {
    /** @param array<string,array{type:string,required?:bool,max?:int,pattern?:string,options?:list<string>,pii?:bool,label?:string}> $fields */
    public function __construct(private array $fields) {}
    public static function defaults(): self { return new self(['first_name' => ['type' => 'string', 'required' => true, 'max' => 80, 'pii' => true, 'label' => 'Nome'], 'last_name' => ['type' => 'string', 'max' => 80, 'pii' => true, 'label' => 'Sobrenome'], 'phone' => ['type' => 'string', 'max' => 20, 'pattern' => '/^\+?[0-9 ()-]{8,20}$/', 'pii' => true, 'label' => 'Telefone'], 'birthdate' => ['type' => 'date', 'pii' => true, 'label' => 'Nascimento'], 'newsletter' => ['type' => 'bool', 'label' => 'Receber novidades']]); }
    public function with(string $key, array $def): self { $f = $this->fields; $f[$key] = $def; return new self($f); }
    /** @return array<string,array<string,mixed>> */ public function describe(): array { return $this->fields; }
    /** @param array<string,mixed> $in @return array{ok:bool,profile:array<string,mixed>,errors:array<string,string>} */
    public function validate(array $in, bool $partial = false): array {
        $out = []; $err = [];
        foreach ($in as $k => $v) if (!isset($this->fields[$k])) $err[(string)$k] = 'Campo desconhecido.';
        foreach ($this->fields as $k => $d) {
            if (!array_key_exists($k, $in)) { if (!$partial && !empty($d['required'])) $err[$k] = 'Obrigatório.'; continue; }
            $v = $in[$k];
            if ($v === null || $v === '') { if (!empty($d['required'])) $err[$k] = 'Obrigatório.'; else $out[$k] = null; continue; }
            switch ($d['type']) {
                case 'string': if (!is_string($v)) { $err[$k] = 'Texto inválido.'; break; } $v = trim($v); if (mb_strlen($v) > ($d['max'] ?? 190)) { $err[$k] = 'Muito longo.'; break; } if (isset($d['pattern']) && !preg_match($d['pattern'], $v)) { $err[$k] = 'Formato inválido.'; break; } $out[$k] = $v; break;
                case 'bool': if (!is_bool($v)) { $err[$k] = 'Valor inválido.'; break; } $out[$k] = $v; break;
                case 'date': if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4))) { $err[$k] = 'Data inválida.'; break; } $out[$k] = $v; break;
                case 'enum': if (!in_array($v, $d['options'] ?? [], true)) { $err[$k] = 'Opção inválida.'; break; } $out[$k] = $v; break;
                default: $err[$k] = 'Tipo não suportado.';
            }
        }
        return ['ok' => !$err, 'profile' => $out, 'errors' => $err];
    }
}
