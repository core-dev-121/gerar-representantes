<?php
declare(strict_types=1);

namespace App;

/**
 * Dados de EXEMPLO (nomes fictícios) para apresentação e treinamento: 4 representantes, médicos nas
 * cidades das unidades, três meses de visitas, encaminhamentos, metas e próximas visitas.
 *
 * Tudo fica ligado aos usuários "@demo.local", então apagar() remove só os exemplos (e o que foi
 * lançado sobre os médicos de exemplo durante o treinamento) e preserva os cadastros reais.
 */
final class Demo
{
    private const DOMINIO = '%@demo.local';

    public static function existe(): bool
    {
        return (bool) Db::value('SELECT 1 FROM usuarios WHERE email LIKE ? LIMIT 1', [self::DOMINIO]);
    }

    /** Só gera em um sistema ainda sem médicos nem visitas, para nunca misturar com dados reais. */
    public static function podeGerar(): bool
    {
        return !self::existe() && !Db::value('SELECT 1 FROM medicos LIMIT 1') && !Db::value('SELECT 1 FROM visitas LIMIT 1');
    }

    /**
     * @param ?string $senha senha dos usuários de exemplo (uso local). Sem senha, recebem uma aleatória
     *                       e ninguém consegue entrar com eles: é o que o painel usa no servidor da clínica.
     */
    public static function gerar(?string $senha = null): array
    {
        $roteamentoOriginal = Settings::get('roteamento');
        Settings::set(['roteamento' => 'linha']); // não sobrecarrega o serviço de rotas com centenas de trechos
        mt_srand(20261216);
        try {
            return self::criar($senha);
        } finally {
            mt_srand();
            Settings::set(['roteamento' => $roteamentoOriginal]);
        }
    }

    public static function apagar(): array
    {
        return Db::tx(static function (): array {
            $dem = 'SELECT id FROM usuarios WHERE email LIKE ?';
            $med = "SELECT id FROM medicos WHERE criado_por IN ({$dem})";
            $d = self::DOMINIO;
            $visitas = Db::exec("DELETE FROM visitas WHERE representante_id IN ({$dem}) OR medico_id IN ({$med})", [$d, $d]);
            Db::exec("DELETE FROM encaminhamentos WHERE medico_id IN ({$med})", [$d]);
            $medicos = Db::exec("DELETE FROM medicos WHERE criado_por IN ({$dem})", [$d]);
            Db::exec('DELETE FROM usuarios WHERE email LIKE ?', [$d]); // metas, roteiro e sessões saem junto
            return ['medicos' => $medicos, 'visitas' => $visitas];
        });
    }

    private static function criar(?string $senha): array
    {
        $unidade = [];
        foreach (Db::all('SELECT id, cidade FROM unidades ORDER BY id') as $un) {
            $unidade[$un['cidade']] = $unidade[$un['cidade']] ?? (int) $un['id'];
        }
        $hash = password_hash($senha ?? bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        $usuario = static fn(string $nome, string $email, string $papel, ?int $un): int => Db::insert('usuarios', [
            'nome' => $nome, 'email' => $email . '@demo.local', 'senha_hash' => $hash, 'papel' => $papel,
            'unidade_id' => $un, 'consentimento_em' => date('Y-m-d H:i:s'),
        ]);
        $recepcao = null;
        if ($senha !== null) {
            $usuario('Gestor Comercial', 'gestor', 'gestor', null);
            $recepcao = $usuario('Recepção BH', 'recepcao', 'recepcao', $unidade['Belo Horizonte'] ?? null);
        }
        $reps = [ // id => ritmo de visitas
            $usuario('Ana Souza', 'ana', 'representante', $unidade['Belo Horizonte'] ?? null)        => 1.25,
            $usuario('Ricardo Silva', 'ricardo', 'representante', $unidade['Ipatinga'] ?? null)      => 1.1,
            $usuario('Marcos Lima', 'marcos', 'representante', $unidade['Uberlândia'] ?? null)       => 0.95,
            $usuario('Juliana Castro', 'juliana', 'representante', $unidade['Vitória da Conquista'] ?? null) => 0.7,
        ];
        $repIds = array_keys($reps);

        $locais = [ // [representante, cidade, UF, DDD, bairro, latitude, longitude]
            [0, 'Belo Horizonte', 'MG', 31, 'Savassi', -19.9386, -43.9351], [0, 'Belo Horizonte', 'MG', 31, 'Lourdes', -19.9320, -43.9440],
            [0, 'Belo Horizonte', 'MG', 31, 'Funcionários', -19.9335, -43.9290], [0, 'Belo Horizonte', 'MG', 31, 'Santa Efigênia', -19.9230, -43.9210],
            [0, 'Nova Lima', 'MG', 31, 'Vila da Serra', -19.9780, -43.9440], [1, 'Ponte Nova', 'MG', 31, 'Palmeiras', -20.4160, -42.9080],
            [1, 'Ipatinga', 'MG', 31, 'Horto', -19.4786, -42.5267], [1, 'Ipatinga', 'MG', 31, 'Centro', -19.4686, -42.5367],
            [2, 'Montes Claros', 'MG', 38, 'Centro', -16.7350, -43.8617], [2, 'Uberlândia', 'MG', 34, 'Centro', -18.9186, -48.2772],
            [2, 'Uberlândia', 'MG', 34, 'Santa Mônica', -18.9180, -48.2400], [3, 'Itabuna', 'BA', 73, 'Centro', -14.7856, -39.2803],
            [3, 'Vitória da Conquista', 'BA', 77, 'Centro', -14.8615, -40.8442], [3, 'Vitória da Conquista', 'BA', 77, 'Candeias', -14.8710, -40.8270],
        ];
        $nomes = ['Pedro Martins', 'Renata Costa', 'Felipe Amaral', 'Carla Menezes', 'Marcos Vieira', 'Lucas Andrade', 'Beatriz Rocha',
            'Fernanda Lopes', 'Gustavo Pires', 'Helena Duarte', 'Igor Nogueira', 'Juliana Prado', 'Karina Melo', 'Leonardo Teixeira',
            'Mariana Freitas', 'Nelson Carvalho', 'Olívia Barros', 'Paulo Ribeiro', 'Raquel Moura', 'Sérgio Batista', 'Tatiana Reis',
            'Vinícius Campos', 'Adriana Lima', 'Bruno Farias', 'Cecília Antunes', 'Daniel Moreira', 'Eduarda Siqueira', 'Fábio Rezende',
            'Gabriela Torres', 'Henrique Bastos', 'Isabela Fontes', 'João Vitor Paiva', 'Larissa Gomes', 'Márcio Tavares', 'Natália Assis',
            'Otávio Brandão', 'Patrícia Leal', 'Rafael Coutinho', 'Sabrina Vasconcelos', 'Thiago Mendonça'];
        $esp = Db::all("SELECT id, nome FROM especialidades WHERE nome IN ('Ginecologia','Obstetrícia','Ginecologia e Obstetrícia','Urologia','Andrologia','Endocrinologia','Reprodução Humana','Mastologia')");
        $clinicas = ['Clínica Vida Mulher', 'Centro Médico Savassi', 'Consultório Integrado', 'Clínica Bem Nascer', 'Instituto da Mulher',
            'Clínica Uro Center', 'Espaço Saúde', 'Clínica Santa Clara', 'Medicina Integrada', 'Clínica Mater'];

        // --- Médicos -----------------------------------------------------------------------------
        $inicio = strtotime(date('Y-m-01', strtotime('-3 months')));
        $medicos = [];
        for ($i = 0; $i < 120; $i++) {
            [$dono, $cidade, $uf, $ddd, $bairro, $cLat, $cLng] = $locais[$i % count($locais)];
            $base = $nomes[$i % count($nomes)];
            $primeiro = explode(' ', $base)[0];
            $sexoF = in_array($primeiro, ['Beatriz', 'Raquel'], true) || (substr($primeiro, -1) === 'a');
            $nome = ($sexoF ? 'Dra. ' : 'Dr. ') . $base . ($i >= count($nomes) ? ' ' . chr(65 + intdiv($i, count($nomes))) . '.' : '');
            $rep = $repIds[$dono];
            $criado = date('Y-m-d H:i:s', $inicio - mt_rand(5, 200) * 86400 + mt_rand(28800, 64800));
            if ($i >= 70) {
                $criado = date('Y-m-d H:i:s', $inicio + mt_rand(0, (int) ((time() - $inicio) / 86400) - 1) * 86400 + mt_rand(28800, 64800));
            }
            $e = $esp[mt_rand(0, count($esp) - 1)];
            $id = Db::insert('medicos', [
                'nome' => $nome, 'crm' => sprintf('CRM-%s %05d', $uf, $i + 1), 'especialidade_id' => $e['id'],
                'clinica' => $clinicas[mt_rand(0, count($clinicas) - 1)], 'telefone' => sprintf('(%d) 90000-%04d', $ddd, $i + 1) /* número inexistente, para ninguém ser chamado por engano */,
                'whatsapp' => mt_rand(0, 3) > 0 ? 1 : 0, 'endereco' => 'Rua Exemplo, ' . mt_rand(10, 2500), 'bairro' => $bairro,
                'cidade' => $cidade, 'uf' => $uf,
                'lat' => round($cLat + (mt_rand(-900, 900) / 100000), 7), 'lng' => round($cLng + (mt_rand(-900, 900) / 100000), 7),
                'geo_fonte' => 'checkin', 'status' => 'prospectado', 'unidade_id' => $unidade[$cidade] ?? null, 'representante_id' => $rep,
                'criado_por' => $rep, 'created_at' => $criado,
            ]);
            Db::insert('medico_status_hist', ['medico_id' => $id, 'status_novo' => 'prospectado', 'usuario_id' => $rep, 'created_at' => $criado]);
            $medicos[$id] = ['rep' => $rep, 'criado' => $criado];
        }

        // Evolução de status ao longo do tempo
        foreach ($medicos as $id => $m) {
            $r = mt_rand(1, 100);
            $t = max(strtotime($m['criado']), $inicio - 60 * 86400) + mt_rand(5, 40) * 86400;
            if ($r <= 55 && $t < time()) {
                Db::insert('medico_status_hist', ['medico_id' => $id, 'status_anterior' => 'prospectado', 'status_novo' => 'negociacao', 'usuario_id' => $m['rep'], 'created_at' => date('Y-m-d H:i:s', $t)]);
                Db::exec("UPDATE medicos SET status = 'negociacao' WHERE id = ?", [$id]);
                $t2 = $t + mt_rand(7, 45) * 86400;
                if ($r <= 33 && $t2 < time()) {
                    Db::insert('medico_status_hist', ['medico_id' => $id, 'status_anterior' => 'negociacao', 'status_novo' => 'parceiro', 'usuario_id' => $m['rep'], 'created_at' => date('Y-m-d H:i:s', $t2)]);
                    Db::exec("UPDATE medicos SET status = 'parceiro' WHERE id = ?", [$id]);
                }
            }
        }

        // --- Visitas ---------------------------------------------------------------------------------------
        $todos = Db::all('SELECT id, lat, lng, representante_id, unidade_id, cidade, created_at FROM medicos WHERE id IN (' . implode(',', array_keys($medicos)) . ')');
        $porRep = [];
        foreach ($todos as $m) {
            $porRep[(int) $m['representante_id']][] = $m;
        }
        $uuid = static function (): string {
            $b = random_bytes(16);
            $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
            $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
            return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
        };
        $total = 0;
        $hoje = date('Y-m-d');
        for ($d = $inicio; date('Y-m-d', $d) <= $hoje; $d += 86400) {
            if ((int) date('N', $d) >= 6) {
                continue;
            }
            $dia = date('Y-m-d', $d);
            foreach ($reps as $rep => $ritmo) {
                if (mt_rand(1, 100) <= 8) {
                    continue; // folga / reunião interna
                }
                $lista = array_values(array_filter($porRep[$rep] ?? [], static fn($m) => substr($m['created_at'], 0, 10) <= $dia));
                if (!$lista) {
                    continue;
                }
                // Cada dia o representante trabalha em uma cidade (BH na maioria dos dias).
                $cidades = array_values(array_unique(array_column($lista, 'cidade')));
                $cidadeDia = (mt_rand(1, 100) <= 60 && in_array('Belo Horizonte', $cidades, true)) ? 'Belo Horizonte' : $cidades[mt_rand(0, count($cidades) - 1)];
                $lista = array_values(array_filter($lista, static fn($m) => $m['cidade'] === $cidadeDia));
                shuffle($lista);
                $qtd = min(count($lista), max(1, (int) round(mt_rand(2, 5) * $ritmo)));
                $hora = strtotime($dia . ' 08:00') + mt_rand(0, 50) * 60;
                if ($dia === $hoje) {
                    $qtd = min($qtd, max(0, (int) floor((time() - $hora) / 3600 / 1.3)));
                }
                for ($k = 0; $k < $qtd; $k++) {
                    $m = $lista[$k];
                    $dur = mt_rand(12, 45);
                    $saida = $hora + $dur * 60;
                    $emAndamento = $dia === $hoje && $saida > time();
                    $alertas = null;
                    $jLat = (mt_rand(-40, 40)) / 100000;
                    $jLng = (mt_rand(-40, 40)) / 100000;
                    if (mt_rand(1, 100) <= 3) {
                        $alertas = 'checkout_fora_raio';
                    } elseif (mt_rand(1, 100) <= 2) {
                        $alertas = 'envio_tardio';
                    }
                    $lat = (float) $m['lat'] + $jLat;
                    $lng = (float) $m['lng'] + $jLng;
                    Db::insert('visitas', [
                        'uuid' => $uuid(), 'representante_id' => $rep, 'medico_id' => $m['id'], 'unidade_id' => $m['unidade_id'],
                        'status' => $emAndamento ? 'em_andamento' : 'concluida',
                        'checkin_em' => date('Y-m-d H:i:s', $hora), 'checkin_lat' => $lat, 'checkin_lng' => $lng,
                        'checkin_precisao' => mt_rand(5, 45), 'checkin_distancia' => (int) round(Geo::distancia((float) $m['lat'], (float) $m['lng'], $lat, $lng)),
                        'checkout_em' => $emAndamento ? null : date('Y-m-d H:i:s', $saida),
                        'checkout_lat' => $emAndamento ? null : $lat + 0.00005, 'checkout_lng' => $emAndamento ? null : $lng - 0.00004,
                        'checkout_precisao' => $emAndamento ? null : mt_rand(5, 40),
                        'checkout_distancia' => $emAndamento ? null : mt_rand(5, $alertas === 'checkout_fora_raio' ? 600 : 90),
                        'duracao_min' => $emAndamento ? null : $dur,
                        'observacoes' => ['Apresentei os serviços da clínica.', 'Deixei material sobre FIV e congelamento de óvulos.',
                            'Médico pediu retorno na próxima semana.', 'Conversamos sobre encaminhamentos de casais.', null][mt_rand(0, 4)],
                        'alertas' => $alertas, 'recebido_em' => date('Y-m-d H:i:s', $hora), 'created_at' => date('Y-m-d H:i:s', $hora),
                    ]);
                    $total++;
                    if ($emAndamento) {
                        break;
                    }
                    $hora = $saida + mt_rand(15, 50) * 60;
                }
                Trechos::recalcularDia($rep, $dia);
            }
        }

        // --- Encaminhamentos ----------------------------------------------------
        $parceiros = Db::all("SELECT m.id, m.unidade_id, (SELECT MIN(h.created_at) FROM medico_status_hist h WHERE h.medico_id = m.id AND h.status_novo IN ('negociacao','parceiro')) desde, m.status FROM medicos m WHERE m.status <> 'prospectado' AND m.id IN (" . implode(',', array_keys($medicos)) . ')');
        $enc = 0;
        foreach ($parceiros as $p) {
            $n = $p['status'] === 'parceiro' ? mt_rand(1, 9) : (mt_rand(1, 100) <= 25 ? 1 : 0);
            $desde = max(strtotime((string) $p['desde']), $inicio - 30 * 86400);
            for ($i = 0; $i < $n; $i++) {
                $t = mt_rand($desde, time());
                Db::insert('encaminhamentos', ['medico_id' => $p['id'], 'unidade_id' => $p['unidade_id'], 'data' => date('Y-m-d', $t),
                    'registrado_por' => $recepcao, 'created_at' => date('Y-m-d H:i:s', $t)]);
                $enc++;
            }
        }

        // --- Metas ----------------------------------------------------------------------------------------
        for ($k = 3; $k >= 0; $k--) {
            $mes = date('Y-m', strtotime("-{$k} months", strtotime(date('Y-m-01'))));
            foreach ($repIds as $rep) {
                Db::exec('INSERT IGNORE INTO metas (representante_id, ano_mes, visitas, novos_medicos, novos_parceiros, encaminhamentos) VALUES (?, ?, 80, 8, 3, 10)', [$rep, $mes]);
            }
        }

        // Roteiro de hoje para o primeiro representante
        foreach (array_slice($porRep[$repIds[0]] ?? [], 0, 3) as $i => $m) {
            Db::exec('INSERT IGNORE INTO roteiro (representante_id, medico_id, data, ordem) VALUES (?, ?, ?, ?)', [$repIds[0], $m['id'], $hoje, $i + 1]);
        }


        // Médicos que precisam receber nova visita
        $motivos = ['Entregar material sobre FIV', 'Retomar conversa sobre parceria', 'Apresentar a equipe da unidade', 'Pediu retorno após as férias', null];
        $k = 0;
        foreach ($repIds as $rep) {
            // os que estão há mais tempo sem visita
            $lista = Db::all('SELECT m.id FROM medicos m LEFT JOIN visitas v ON v.medico_id = m.id WHERE m.representante_id = ? GROUP BY m.id ORDER BY MAX(v.checkin_em), m.id LIMIT 5', [$rep]);
            foreach ($lista as $i => $m) {
                Db::exec('UPDATE medicos SET retorno_em = ?, retorno_motivo = ? WHERE id = ?',
                    [date('Y-m-d', strtotime($hoje . ' ' . [-2, 0, 1, 4, 8][$i] . ' days')), $motivos[$k++ % count($motivos)], $m['id']]);
            }
        }

        return ['medicos' => count($medicos), 'visitas' => $total, 'encaminhamentos' => $enc];
    }
}
