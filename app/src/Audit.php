<?php
declare(strict_types=1);

namespace App;

/** Trilha de auditoria: quem fez o quê e quando (exigência de segurança/LGPD). */
final class Audit
{
    public static function log(string $acao, ?string $entidade = null, ?int $entidadeId = null, $detalhes = null): void
    {
        try {
            $u = Auth::user();
            Db::insert('auditoria', [
                'usuario_id'  => $u['id'] ?? null,
                'acao'        => $acao,
                'entidade'    => $entidade,
                'entidade_id' => $entidadeId,
                'detalhes'    => $detalhes === null ? null
                    : (is_string($detalhes) ? $detalhes : json_encode($detalhes, JSON_UNESCAPED_UNICODE)),
                'ip'          => Http::ip(),
            ]);
        } catch (\Throwable $e) {
            error_log('Falha ao registrar auditoria: ' . $e->getMessage());
        }
    }
}
