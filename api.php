<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$host = '127.0.0.1';
$db   = 'ordem_paranormal_horas';
$user = 'root';
$pass = '';
$dsn  = "mysql:host=$host;dbname=$db;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['erro' => 'Falha ao conectar no MySQL: ' . $e->getMessage()]);
    exit;
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

$FACCOES_VALIDAS = ['Ordo Realitas', 'Escriptas', 'Neutro / Outros'];
$STATUS_VALIDOS  = ['Vivo', 'Morto', 'Desaparecido', 'Desconhecido'];

/**
 * Sincroniza a linha do tempo cronológica de um personagem:
 * 1. Propaga mudanças de status apenas para episódios cronologicamente posteriores.
 * 2. Atualiza o resumo da temporada (personagem_temporada) preservando nome_na_temporada.
 * 3. Atualiza facção e status_vida atuais do personagem com base na temporada mais recente.
 */
function sincronizarLinhaDoTempoPersonagem(PDO $pdo, int $personagemId, ?int $episodioOrigemId = null, ?string $novoStatusOrigem = null): void
{
    if ($episodioOrigemId !== null && $novoStatusOrigem !== null) {
        $stmtEp = $pdo->prepare("
            SELECT e.id, e.numero, t.dt_lancamento, t.id AS temporada_id
            FROM episodios e
            INNER JOIN temporadas t ON t.id = e.temporada_id
            WHERE e.id = ?
        ");
        $stmtEp->execute([$episodioOrigemId]);
        $epInfo = $stmtEp->fetch();

        if ($epInfo) {
            $updPosteriores = $pdo->prepare("
                UPDATE participacoes pa
                INNER JOIN episodios e ON e.id = pa.episodio_id
                INNER JOIN temporadas t ON t.id = e.temporada_id
                SET pa.status_na_sessao = ?
                WHERE pa.personagem_id = ?
                  AND (
                      t.dt_lancamento > ?
                      OR (t.dt_lancamento = ? AND t.id > ?)
                      OR (t.id = ? AND e.numero > ?)
                  )
            ");
            $updPosteriores->execute([
                $novoStatusOrigem,
                $personagemId,
                $epInfo['dt_lancamento'],
                $epInfo['dt_lancamento'],
                (int)$epInfo['temporada_id'],
                (int)$epInfo['temporada_id'],
                (int)$epInfo['numero']
            ]);
        }
    }

    $stmtTemps = $pdo->prepare("
        SELECT DISTINCT e.temporada_id
        FROM participacoes pa
        INNER JOIN episodios e ON e.id = pa.episodio_id
        WHERE pa.personagem_id = ?
    ");
    $stmtTemps->execute([$personagemId]);
    $temporadasIds = $stmtTemps->fetchAll(PDO::FETCH_COLUMN);

    foreach ($temporadasIds as $tempId) {
        $stmtUltimoEp = $pdo->prepare("
            SELECT pa.lado_na_sessao, pa.status_na_sessao
            FROM participacoes pa
            INNER JOIN episodios e ON e.id = pa.episodio_id
            WHERE pa.personagem_id = ? AND e.temporada_id = ?
            ORDER BY e.numero DESC, e.id DESC
            LIMIT 1
        ");
        $stmtUltimoEp->execute([$personagemId, (int)$tempId]);
        $ultimoEp = $stmtUltimoEp->fetch();

        if ($ultimoEp) {
            $upsertPT = $pdo->prepare("
                INSERT INTO personagem_temporada (personagem_id, temporada_id, faccao_na_temporada, status_na_temporada)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    faccao_na_temporada = VALUES(faccao_na_temporada),
                    status_na_temporada = VALUES(status_na_temporada)
            ");
            $upsertPT->execute([
                $personagemId,
                (int)$tempId,
                $ultimoEp['lado_na_sessao'],
                $ultimoEp['status_na_sessao']
            ]);
        }
    }

    $stmtUltimaTemp = $pdo->prepare("
        SELECT pt.faccao_na_temporada, pt.status_na_temporada
        FROM personagem_temporada pt
        INNER JOIN temporadas t ON t.id = pt.temporada_id
        WHERE pt.personagem_id = ?
        ORDER BY t.dt_lancamento DESC, t.id DESC
        LIMIT 1
    ");
    $stmtUltimaTemp->execute([$personagemId]);
    $ultimaTemp = $stmtUltimaTemp->fetch();

    if ($ultimaTemp) {
        $updPers = $pdo->prepare("UPDATE personagens SET faccao = ?, status_vida = ? WHERE id = ?");
        $updPers->execute([$ultimaTemp['faccao_na_temporada'], $ultimaTemp['status_na_temporada'], $personagemId]);
    }
}

try {
    if ($method === 'GET' && $action === 'dashboard') {
        $temporadas = $pdo->query("
            SELECT t.id, t.nome, t.sigla, t.dt_lancamento, t.tipo, t.max_episodios,
                   COUNT(DISTINCT e.id) AS total_episodios,
                   COALESCE(SUM(e.duracao_minutos), 0) AS total_minutos
            FROM temporadas t
            LEFT JOIN episodios e ON e.temporada_id = t.id
            GROUP BY t.id
            ORDER BY t.dt_lancamento ASC, t.id ASC
        ")->fetchAll();

        $episodios = $pdo->query("
            SELECT e.id, e.temporada_id, e.numero, e.titulo, e.duracao_minutos, e.data_exibicao,
                   t.sigla AS temporada_sigla, t.nome AS temporada_nome
            FROM episodios e
            INNER JOIN temporadas t ON t.id = e.temporada_id
            ORDER BY t.dt_lancamento ASC, e.temporada_id ASC, e.numero ASC
        ")->fetchAll();

        $personagens = $pdo->query("
            SELECT p.id, p.nome, p.jogador, p.faccao, p.status_vida,
                   COALESCE(SUM(pa.minutos_participados), 0) AS total_minutos,
                   COUNT(DISTINCT pa.episodio_id) AS total_episodios
            FROM personagens p
            LEFT JOIN participacoes pa ON pa.personagem_id = p.id
            GROUP BY p.id
            ORDER BY total_minutos DESC, p.nome ASC
        ")->fetchAll();

        $personagemTemporada = $pdo->query("
            SELECT pt.id, pt.personagem_id, pt.temporada_id, pt.nome_na_temporada,
                   pt.faccao_na_temporada, pt.status_na_temporada,
                   p.nome AS personagem_nome, p.jogador AS personagem_jogador,
                   t.nome AS temporada_nome, t.sigla AS temporada_sigla, t.dt_lancamento AS temporada_ano
            FROM personagem_temporada pt
            INNER JOIN personagens p ON p.id = pt.personagem_id
            INNER JOIN temporadas t ON t.id = pt.temporada_id
            ORDER BY t.dt_lancamento ASC, t.id ASC, p.nome ASC
        ")->fetchAll();

        $participacoes = $pdo->query("
            SELECT pa.id, pa.personagem_id, pa.episodio_id,
                   pa.lado_na_sessao, pa.status_na_sessao, pa.minutos_participados, pa.observacao,
                   e.numero AS ep_numero, e.titulo AS ep_titulo, e.temporada_id,
                   t.nome AS temporada_nome, t.sigla AS temporada_sigla, t.dt_lancamento AS temporada_ano,
                   p.nome AS personagem_nome, p.faccao AS personagem_faccao,
                   pt.nome_na_temporada, pt.faccao_na_temporada, pt.status_na_temporada
            FROM participacoes pa
            INNER JOIN episodios e ON e.id = pa.episodio_id
            INNER JOIN temporadas t ON t.id = e.temporada_id
            INNER JOIN personagens p ON p.id = pa.personagem_id
            LEFT JOIN personagem_temporada pt
                   ON pt.personagem_id = pa.personagem_id AND pt.temporada_id = e.temporada_id
            ORDER BY t.dt_lancamento ASC, t.id ASC, e.numero ASC, p.nome ASC
        ")->fetchAll();

        echo json_encode([
            'temporadas'           => $temporadas,
            'episodios'            => $episodios,
            'personagens'          => $personagens,
            'personagem_temporada' => $personagemTemporada,
            'participacoes'        => $participacoes,
        ]);
        exit;
    }

    if ($method === 'POST' && $action === 'add_temporada') {
        $data   = json_decode(file_get_contents('php://input'), true) ?? [];
        $nome   = trim((string)($data['nome'] ?? ''));
        $sigla  = strtoupper(trim((string)($data['sigla'] ?? '')));
        $ano    = trim((string)($data['dt_lancamento'] ?? ''));
        $tipo   = $data['tipo'] ?? 'Principal';
        $maxEps = (int)($data['max_episodios'] ?? 1);

        if ($nome === '' || $sigla === '' || !preg_match('/^\d{4}$/', $ano) || !in_array($tipo, ['Principal', 'Spin-off'], true) || $maxEps <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Preencha nome, sigla, ano válido (4 dígitos), tipo e máximo de episódios (> 0).']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO temporadas (nome, sigla, dt_lancamento, tipo, max_episodios) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$nome, $sigla, $ano, $tipo, $maxEps]);
        echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        exit;
    }

    if ($method === 'POST' && $action === 'update_temporada') {
        $data   = json_decode(file_get_contents('php://input'), true) ?? [];
        $id     = (int)($data['id'] ?? 0);
        $nome   = trim((string)($data['nome'] ?? ''));
        $sigla  = strtoupper(trim((string)($data['sigla'] ?? '')));
        $ano    = trim((string)($data['dt_lancamento'] ?? ''));
        $tipo   = $data['tipo'] ?? 'Principal';
        $maxEps = (int)($data['max_episodios'] ?? 1);

        if ($id <= 0 || $nome === '' || $sigla === '' || !preg_match('/^\d{4}$/', $ano) || !in_array($tipo, ['Principal', 'Spin-off'], true) || $maxEps <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Dados inválidos para atualizar a temporada.']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE temporadas SET nome = ?, sigla = ?, dt_lancamento = ?, tipo = ?, max_episodios = ? WHERE id = ?");
        $stmt->execute([$nome, $sigla, $ano, $tipo, $maxEps, $id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'delete_temporada') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'ID inválido.']);
            exit;
        }
        $stmt = $pdo->prepare("DELETE FROM temporadas WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'add_personagem') {
        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $nome    = trim((string)($data['nome'] ?? ''));
        $jogador = trim((string)($data['jogador'] ?? ''));
        $faccao  = $data['faccao'] ?? 'Ordo Realitas';
        $status  = $data['status_vida'] ?? 'Vivo';

        if ($nome === '' || !in_array($faccao, $FACCOES_VALIDAS, true) || !in_array($status, $STATUS_VALIDOS, true)) {
            http_response_code(400);
            echo json_encode(['erro' => 'Dados do personagem inválidos.']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO personagens (nome, jogador, faccao, status_vida) VALUES (?, ?, ?, ?)");
        $stmt->execute([$nome, $jogador !== '' ? $jogador : null, $faccao, $status]);
        echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        exit;
    }

    if ($method === 'POST' && $action === 'update_personagem') {
        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $id      = (int)($data['id'] ?? 0);
        $nome    = trim((string)($data['nome'] ?? ''));
        $jogador = trim((string)($data['jogador'] ?? ''));
        $faccao  = $data['faccao'] ?? 'Ordo Realitas';
        $status  = $data['status_vida'] ?? 'Vivo';

        if ($id <= 0 || $nome === '' || !in_array($faccao, $FACCOES_VALIDAS, true) || !in_array($status, $STATUS_VALIDOS, true)) {
            http_response_code(400);
            echo json_encode(['erro' => 'Dados inválidos para atualizar o personagem.']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE personagens SET nome = ?, jogador = ?, faccao = ?, status_vida = ? WHERE id = ?");
        $stmt->execute([$nome, $jogador !== '' ? $jogador : null, $faccao, $status, $id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'delete_personagem') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'ID inválido.']);
            exit;
        }
        $stmt = $pdo->prepare("DELETE FROM personagens WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'save_personagem_temporada') {
        $data         = json_decode(file_get_contents('php://input'), true) ?? [];
        $personagemId = (int)($data['personagem_id'] ?? 0);
        $temporadaId  = (int)($data['temporada_id'] ?? 0);
        $nomeTemp     = trim((string)($data['nome_na_temporada'] ?? ''));
        $faccaoTemp   = in_array(($data['faccao_na_temporada'] ?? ''), $FACCOES_VALIDAS, true) ? $data['faccao_na_temporada'] : 'Ordo Realitas';
        $statusTemp   = in_array(($data['status_na_temporada'] ?? ''), $STATUS_VALIDOS, true) ? $data['status_na_temporada'] : 'Vivo';

        if ($personagemId <= 0 || $temporadaId <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Selecione o personagem e a temporada.']);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO personagem_temporada (personagem_id, temporada_id, nome_na_temporada, faccao_na_temporada, status_na_temporada)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                nome_na_temporada   = VALUES(nome_na_temporada),
                faccao_na_temporada = VALUES(faccao_na_temporada),
                status_na_temporada = VALUES(status_na_temporada)
        ");
        $stmt->execute([
            $personagemId,
            $temporadaId,
            $nomeTemp !== '' ? $nomeTemp : null,
            $faccaoTemp,
            $statusTemp
        ]);

        $updParts = $pdo->prepare("
            UPDATE participacoes pa
            INNER JOIN episodios e ON e.id = pa.episodio_id
            SET pa.lado_na_sessao = ?
            WHERE pa.personagem_id = ? AND e.temporada_id = ?
        ");
        $updParts->execute([$faccaoTemp, $personagemId, $temporadaId]);

        $stmtUltEp = $pdo->prepare("
            SELECT pa.id
            FROM participacoes pa
            INNER JOIN episodios e ON e.id = pa.episodio_id
            WHERE pa.personagem_id = ? AND e.temporada_id = ?
            ORDER BY e.numero DESC, e.id DESC
            LIMIT 1
        ");
        $stmtUltEp->execute([$personagemId, $temporadaId]);
        $ultPartId = $stmtUltEp->fetchColumn();
        if ($ultPartId) {
            $pdo->prepare("UPDATE participacoes SET status_na_sessao = ? WHERE id = ?")->execute([$statusTemp, (int)$ultPartId]);
        }

        sincronizarLinhaDoTempoPersonagem($pdo, $personagemId);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'delete_personagem_temporada') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'ID inválido.']);
            exit;
        }

        $stmtGet = $pdo->prepare("SELECT personagem_id FROM personagem_temporada WHERE id = ?");
        $stmtGet->execute([$id]);
        $row = $stmtGet->fetch();

        $stmt = $pdo->prepare("DELETE FROM personagem_temporada WHERE id = ?");
        $stmt->execute([$id]);

        if ($row) {
            sincronizarLinhaDoTempoPersonagem($pdo, (int)$row['personagem_id']);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'add_episodio') {
        $data        = json_decode(file_get_contents('php://input'), true) ?? [];
        $temporadaId = (int)($data['temporada_id'] ?? 0);
        $numero      = (int)($data['numero'] ?? 0);
        $titulo      = trim((string)($data['titulo'] ?? ''));
        $duracao     = (int)($data['duracao_minutos'] ?? 0);
        $dataExib    = !empty($data['data_exibicao']) ? $data['data_exibicao'] : null;
        $parts       = $data['participantes'] ?? [];

        if ($temporadaId <= 0 || $numero <= 0 || $titulo === '' || $duracao <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Preencha temporada, número, título e duração (> 0 min).']);
            exit;
        }

        $stmtCheck = $pdo->prepare("
            SELECT t.nome, t.sigla, t.max_episodios, COUNT(e.id) AS registrados
            FROM temporadas t
            LEFT JOIN episodios e ON e.temporada_id = t.id
            WHERE t.id = ?
            GROUP BY t.id
        ");
        $stmtCheck->execute([$temporadaId]);
        $tempInfo = $stmtCheck->fetch();

        if (!$tempInfo) {
            http_response_code(404);
            echo json_encode(['erro' => 'Temporada não encontrada.']);
            exit;
        }

        if ($numero > (int)$tempInfo['max_episodios']) {
            http_response_code(400);
            echo json_encode(['erro' => "O episódio #{$numero} excede o máximo permitido para [{$tempInfo['sigla']}] (máx: {$tempInfo['max_episodios']})."]);
            exit;
        }

        if ((int)$tempInfo['registrados'] >= (int)$tempInfo['max_episodios']) {
            http_response_code(400);
            echo json_encode(['erro' => "A temporada [{$tempInfo['sigla']}] já atingiu o limite de {$tempInfo['max_episodios']} episódio(s)."]);
            exit;
        }

        $pdo->beginTransaction();

        $stmtEp = $pdo->prepare("
            INSERT INTO episodios (temporada_id, numero, titulo, duracao_minutos, data_exibicao)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtEp->execute([$temporadaId, $numero, $titulo, $duracao, $dataExib]);
        $episodioId = (int)$pdo->lastInsertId();

        if (is_array($parts) && count($parts) > 0) {
            $stmtPart = $pdo->prepare("
                INSERT INTO participacoes (personagem_id, episodio_id, lado_na_sessao, status_na_sessao, minutos_participados, observacao)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmtUpdAlias = $pdo->prepare("
                UPDATE personagem_temporada
                SET nome_na_temporada = ?
                WHERE personagem_id = ? AND temporada_id = ?
            ");

            foreach ($parts as $p) {
                $pId        = (int)($p['personagem_id'] ?? 0);
                $faccaoTemp = in_array(($p['faccao_na_temporada'] ?? ''), $FACCOES_VALIDAS, true) ? $p['faccao_na_temporada'] : 'Ordo Realitas';
                $statusSess = in_array(($p['status_na_temporada'] ?? ''), $STATUS_VALIDOS, true) ? $p['status_na_temporada'] : 'Vivo';
                $mins       = (int)($p['minutos_participados'] ?? $duracao);
                $obs        = trim((string)($p['observacao'] ?? ''));
                $aliasTemp  = trim((string)($p['nome_na_temporada'] ?? ''));

                if ($pId > 0 && $mins > 0) {
                    $stmtPart->execute([$pId, $episodioId, $faccaoTemp, $statusSess, $mins, $obs !== '' ? $obs : null]);
                    sincronizarLinhaDoTempoPersonagem($pdo, $pId, $episodioId, $statusSess);
                    if ($aliasTemp !== '') {
                        $stmtUpdAlias->execute([$aliasTemp, $pId, $temporadaId]);
                    }
                }
            }
        }

        $pdo->commit();
        echo json_encode(['ok' => true, 'id' => $episodioId]);
        exit;
    }

    if ($method === 'POST' && $action === 'update_episodio') {
        $data        = json_decode(file_get_contents('php://input'), true) ?? [];
        $id          = (int)($data['id'] ?? 0);
        $temporadaId = (int)($data['temporada_id'] ?? 0);
        $numero      = (int)($data['numero'] ?? 0);
        $titulo      = trim((string)($data['titulo'] ?? ''));
        $duracao     = (int)($data['duracao_minutos'] ?? 0);
        $dataExib    = !empty($data['data_exibicao']) ? $data['data_exibicao'] : null;
        $hasPartsKey = array_key_exists('participantes', $data);
        $parts       = $data['participantes'] ?? [];

        if ($id <= 0 || $temporadaId <= 0 || $numero <= 0 || $titulo === '' || $duracao <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Dados inválidos para atualizar o episódio.']);
            exit;
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            UPDATE episodios
            SET temporada_id = ?, numero = ?, titulo = ?, duracao_minutos = ?, data_exibicao = ?
            WHERE id = ?
        ");
        $stmt->execute([$temporadaId, $numero, $titulo, $duracao, $dataExib, $id]);

        if ($hasPartsKey && is_array($parts)) {
            $stmtAntigos = $pdo->prepare("SELECT DISTINCT personagem_id FROM participacoes WHERE episodio_id = ?");
            $stmtAntigos->execute([$id]);
            $antigosIds = $stmtAntigos->fetchAll(PDO::FETCH_COLUMN);

            $delParts = $pdo->prepare("DELETE FROM participacoes WHERE episodio_id = ?");
            $delParts->execute([$id]);

            $stmtPart = $pdo->prepare("
                INSERT INTO participacoes (personagem_id, episodio_id, lado_na_sessao, status_na_sessao, minutos_participados, observacao)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmtUpdAlias = $pdo->prepare("
                UPDATE personagem_temporada
                SET nome_na_temporada = ?
                WHERE personagem_id = ? AND temporada_id = ?
            ");

            $atualizadosIds = [];
            foreach ($parts as $p) {
                $pId        = (int)($p['personagem_id'] ?? 0);
                $faccaoTemp = in_array(($p['faccao_na_temporada'] ?? ''), $FACCOES_VALIDAS, true) ? $p['faccao_na_temporada'] : 'Ordo Realitas';
                $statusSess = in_array(($p['status_na_temporada'] ?? ''), $STATUS_VALIDOS, true) ? $p['status_na_temporada'] : 'Vivo';
                $mins       = (int)($p['minutos_participados'] ?? $duracao);
                $obs        = trim((string)($p['observacao'] ?? ''));
                $aliasTemp  = trim((string)($p['nome_na_temporada'] ?? ''));

                if ($pId > 0 && $mins > 0) {
                    $stmtPart->execute([$pId, $id, $faccaoTemp, $statusSess, $mins, $obs !== '' ? $obs : null]);
                    sincronizarLinhaDoTempoPersonagem($pdo, $pId, $id, $statusSess);
                    if (array_key_exists('nome_na_temporada', $p)) {
                        $stmtUpdAlias->execute([$aliasTemp !== '' ? $aliasTemp : null, $pId, $temporadaId]);
                    }
                    $atualizadosIds[] = $pId;
                }
            }

            foreach ($antigosIds as $antigoId) {
                if (!in_array((int)$antigoId, $atualizadosIds, true)) {
                    sincronizarLinhaDoTempoPersonagem($pdo, (int)$antigoId);
                }
            }
        }

        $pdo->commit();
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'delete_episodio') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'ID inválido.']);
            exit;
        }
        $stmt = $pdo->prepare("DELETE FROM episodios WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'add_participacao') {
        $data         = json_decode(file_get_contents('php://input'), true) ?? [];
        $personagemId = (int)($data['personagem_id'] ?? 0);
        $episodioId   = (int)($data['episodio_id'] ?? 0);
        $lado         = in_array(($data['lado_na_sessao'] ?? ''), $FACCOES_VALIDAS, true) ? $data['lado_na_sessao'] : 'Ordo Realitas';
        $statusSess   = in_array(($data['status_na_sessao'] ?? ''), $STATUS_VALIDOS, true) ? $data['status_na_sessao'] : 'Vivo';
        $minutos      = (int)($data['minutos_participados'] ?? 0);
        $obs          = trim((string)($data['observacao'] ?? ''));

        if ($personagemId <= 0 || $episodioId <= 0 || $minutos <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Selecione personagem, episódio e minutos (> 0).']);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO participacoes (personagem_id, episodio_id, lado_na_sessao, status_na_sessao, minutos_participados, observacao)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $personagemId,
            $episodioId,
            $lado,
            $statusSess,
            $minutos,
            $obs !== '' ? $obs : null
        ]);

        sincronizarLinhaDoTempoPersonagem($pdo, $personagemId, $episodioId, $statusSess);
        echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        exit;
    }

    if ($method === 'POST' && $action === 'update_participacao') {
        $data         = json_decode(file_get_contents('php://input'), true) ?? [];
        $id           = (int)($data['id'] ?? 0);
        $personagemId = (int)($data['personagem_id'] ?? 0);
        $episodioId   = (int)($data['episodio_id'] ?? 0);
        $lado         = in_array(($data['lado_na_sessao'] ?? ''), $FACCOES_VALIDAS, true) ? $data['lado_na_sessao'] : 'Ordo Realitas';
        $statusSess   = in_array(($data['status_na_sessao'] ?? ''), $STATUS_VALIDOS, true) ? $data['status_na_sessao'] : 'Vivo';
        $minutos      = (int)($data['minutos_participados'] ?? 0);
        $obs          = trim((string)($data['observacao'] ?? ''));

        if ($id <= 0 || $personagemId <= 0 || $episodioId <= 0 || $minutos <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Dados inválidos para atualizar a participação.']);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE participacoes
            SET personagem_id = ?, episodio_id = ?, lado_na_sessao = ?, status_na_sessao = ?, minutos_participados = ?, observacao = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $personagemId,
            $episodioId,
            $lado,
            $statusSess,
            $minutos,
            $obs !== '' ? $obs : null,
            $id
        ]);

        sincronizarLinhaDoTempoPersonagem($pdo, $personagemId, $episodioId, $statusSess);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($method === 'POST' && $action === 'delete_participacao') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id   = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'ID inválido.']);
            exit;
        }

        $stmtGet = $pdo->prepare("SELECT personagem_id FROM participacoes WHERE id = ?");
        $stmtGet->execute([$id]);
        $row = $stmtGet->fetch();

        $stmt = $pdo->prepare("DELETE FROM participacoes WHERE id = ?");
        $stmt->execute([$id]);

        if ($row) {
            sincronizarLinhaDoTempoPersonagem($pdo, (int)$row['personagem_id']);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    http_response_code(404);
    echo json_encode(['erro' => 'Rota não encontrada.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['erro' => $e->getMessage()]);
}