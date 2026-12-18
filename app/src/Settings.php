<?php
declare(strict_types=1);

namespace App;

/** Parâmetros do sistema editáveis no painel (tabela `configuracoes`). */
final class Settings
{
    public const DEFAULTS = [
        // Validação de check-in / check-out
        'raio_checkin_m'      => 150,          // distância máxima até o consultório
        'raio_endereco_m'     => 1000,         // tolerância quando a posição do consultório veio só do endereço
        'precisao_max_m'      => 100,          // precisão mínima exigida do GPS
        'velocidade_max_kmh'  => 120,          // acima disso, deslocamento entre visitas é "impossível"
        'politica_fora_raio'  => 'bloquear',   // bloquear | sinalizar
        // Quilometragem e mapas
        'roteamento'          => 'osrm',       // osrm | ors | linha
        'osrm_url'            => 'https://router.project-osrm.org',
        'ors_api_key'         => '',
        'fator_linha_reta'    => 1.3,          // usado quando o serviço de rotas não responde
        'geocodificacao'      => 'nominatim',  // nominatim | desligado
        'contato_tecnico'     => '',           // e-mail informado ao Nominatim (política de uso)
        // Ranking (pontos por indicador)
        'pontos_visita'          => 1,
        'pontos_novo_medico'     => 2,
        'pontos_parceiro'        => 10,
        'pontos_encaminhamento'  => 3,
        // Segurança e LGPD
        'sessao_dias'         => 30,
        'retencao_gps_meses'  => 24,
        'empresa_nome'        => 'Gerar in Vitro',
        'encarregado_lgpd'    => '',           // nome/e-mail do encarregado (DPO)
        'aviso_privacidade'   => "Este aplicativo registra a sua localização (GPS) somente nos momentos em que você faz o check-in e o check-out de uma visita. Não há rastreamento em segundo plano nem fora do horário de trabalho.\n\nFinalidade: comprovar as visitas aos médicos, calcular a quilometragem entre visitas e gerar indicadores de produtividade.\n\nBase legal: execução do contrato de trabalho/representação e legítimo interesse da clínica (LGPD, art. 7º, V e IX).\n\nAcesso: apenas você, os gestores e os administradores autorizados. Os dados ficam em servidor contratado pela clínica e não são compartilhados com terceiros para fins comerciais.\n\nRetenção: as coordenadas detalhadas são apagadas automaticamente após o prazo configurado; permanecem apenas os totais (visitas, km e tempos).\n\nSeus direitos: você pode baixar uma cópia dos seus dados no menu Perfil e solicitar correção ou exclusão ao encarregado de dados da clínica.",
        'ultima_manutencao'   => '',
    ];

    /** Chaves que o aplicativo do representante pode ler. */
    public const PUBLICAS = [
        'raio_checkin_m', 'raio_endereco_m', 'precisao_max_m', 'politica_fora_raio', 'empresa_nome', 'encarregado_lgpd',
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = [];
            try {
                foreach (Db::all('SELECT chave, valor FROM configuracoes') as $r) {
                    $rows[$r['chave']] = $r['valor'];
                }
            } catch (\PDOException $e) {
                $rows = [];
            }
            $out = [];
            foreach (self::DEFAULTS as $k => $default) {
                $v = $rows[$k] ?? null;
                if ($v === null) {
                    $out[$k] = $default;
                } elseif (is_int($default)) {
                    $out[$k] = (int) $v;
                } elseif (is_float($default)) {
                    $out[$k] = (float) $v;
                } else {
                    $out[$k] = (string) $v;
                }
            }
            self::$cache = $out;
        }
        return self::$cache;
    }

    /** @return mixed */
    public static function get(string $key)
    {
        return self::all()[$key] ?? null;
    }

    public static function publicas(): array
    {
        return array_intersect_key(self::all(), array_flip(self::PUBLICAS));
    }

    public static function set(array $values): void
    {
        foreach ($values as $k => $v) {
            if (!array_key_exists($k, self::DEFAULTS)) {
                continue;
            }
            Db::exec(
                'INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
                [$k, is_bool($v) ? (int) $v : (string) $v]
            );
        }
        self::$cache = null;
    }
}
