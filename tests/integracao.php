<?php
/**
 * Testes funcionais e de concorrência contra um Firebird 3 real e
 * descartável, criado pelo database.sql. (A regressão da parcela
 * mínima e da soma do carnê fica em tests/teste_parcelas.php.)
 *
 * Uso:
 *   TEST_FB_DB=/caminho/crediario_teste.fdb \
 *   TEST_FB_USER=SYSDBA TEST_FB_PASS=... php tests/integracao.php
 *
 * Cliente fictício TESTE-*; apaga tudo no fim.
 */
require __DIR__ . '/../app/funcoes.php';

function conectarTeste(): PDO
{
    $db = getenv('TEST_FB_DB') ?: '';
    if ($db === '') {
        fwrite(STDERR, "Defina TEST_FB_DB (banco Firebird descartável do database.sql).\n");
        exit(2);
    }
    $host = getenv('TEST_FB_HOST') ?: 'localhost';
    $pdo = new PDO(
        "firebird:dbname=$host:$db;charset=UTF8",
        getenv('TEST_FB_USER') ?: 'SYSDBA',
        getenv('TEST_FB_PASS') ?: ''
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

// Trabalhador: baixa disputada entre dois processos, do mesmo jeito
// que public/baixar.php (trava na parcela, recalcula encargo, grava).
// worker <parcela_id>
if (($argv[1] ?? '') === 'worker') {
    $pdo = conectarTeste();
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    try {
        $id = (int) $argv[2];
        $baixou = false;
        transacao($pdo, function () use ($pdo, $id, &$baixou) {
            $stmt = $pdo->prepare(
                'SELECT valor, vencimento, pago_em,
                        encargo_atraso(valor, vencimento, CURRENT_DATE) AS encargo
                   FROM parcelas WHERE id = ? WITH LOCK'
            );
            $stmt->execute([$id]);
            $atual = $stmt->fetch();
            if (!$atual || !empty($atual['PAGO_EM'])) {
                return;
            }
            $valor = (float) $atual['VALOR'];
            $encargo = (float) $atual['ENCARGO'];
            $multa = $encargo > 0 ? round($valor * 0.02, 2) : 0.0;
            $pdo->prepare(
                'UPDATE parcelas
                    SET pago_em = CURRENT_DATE, valor_pago = ?, multa = ?,
                        juros = ?, forma = ?
                  WHERE id = ?'
            )->execute([
                round($valor + $encargo, 2), $multa,
                round($encargo - $multa, 2), 'Pix', $id,
            ]);
            $baixou = true;
        });
        echo $baixou ? "OK\n" : "ERRO: já baixada\n";
    } catch (Throwable $e) {
        echo 'ERRO: ' . $e->getMessage() . "\n";
    }
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

// --- Leitura de valor ---------------------------------------------------
caso('valor "1.234,56" lê 1234.56', lerValor('1.234,56') === 1234.56);
caso('valor malformado "1.2.3,45" é recusado', lerValor('1.2.3,45') === null);
caso('valor malformado "12.34,56" é recusado', lerValor('12.34,56') === null);

$pdo = conectarTeste();
$clienteId = null;

try {
    caso('usuário de exemplo entra com a senha documentada', (function () use ($pdo) {
        $hash = $pdo->query(
            "SELECT senha_hash FROM usuarios WHERE email = 'dono@exemplo.com'"
        )->fetchColumn();
        return $hash && password_verify('crediario123', $hash)
            && !password_verify('errada', $hash);
    })());
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    // Encargo: multa 2% + juros 1% ao mês proporcionais, exato no DECIMAL.
    $encargo = function (string $valor, string $venc, string $data) use ($pdo): string {
        $stmt = $pdo->prepare('SELECT encargo_atraso(?, ?, ?) FROM RDB$DATABASE');
        $stmt->execute([$valor, $venc, $data]);
        $resultado = number_format((float) $stmt->fetchColumn(), 2, '.', '');
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        return $resultado;
    };
    caso('encargo de 30 dias em R$ 100,00 é R$ 3,00 (2,00 multa + 1,00 juros)',
        $encargo('100.00', '2026-01-01', '2026-01-31') === '3.00');
    caso('encargo de 15 dias em R$ 100,00 é R$ 2,50',
        $encargo('100.00', '2026-01-01', '2026-01-16') === '2.50');
    caso('sem atraso, encargo é zero',
        $encargo('100.00', '2026-01-10', '2026-01-10') === '0.00'
        && $encargo('100.00', '2026-01-10', '2026-01-05') === '0.00');

    $stmt = $pdo->prepare(
        "INSERT INTO clientes (nome, telefone) VALUES ('TESTE-Cliente', NULL) RETURNING id"
    );
    $stmt->execute();
    $clienteId = (int) $stmt->fetchColumn();
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    // Venda de R$ 1.000 em 3x, primeira parcela vencida há 30 dias.
    $stmt = $pdo->prepare(
        'INSERT INTO vendas (cliente_id, descricao, valor_total, entrada, qtd_parcelas, primeira_parcela)
         VALUES (?, ?, 1000.00, 0, 3, CURRENT_DATE - 30) RETURNING id'
    );
    $stmt->execute([$clienteId, 'TESTE venda']);
    $vendaId = (int) $stmt->fetchColumn();
    $pdo->prepare('EXECUTE PROCEDURE gerar_parcelas(?)')->execute([$vendaId]);
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    $parcelas = conectarTeste()->query(
        "SELECT * FROM vw_parcelas WHERE venda_id = $vendaId ORDER BY numero"
    )->fetchAll();
    caso('carnê nasce com 3 parcelas somando o financiado, sobra na última',
        count($parcelas) === 3
        && number_format(array_sum(array_column($parcelas, 'VALOR')), 2, '.', '') === '1000.00'
        && number_format((float) $parcelas[2]['VALOR'], 2, '.', '') === '333.34');
    caso('view mostra 30 dias de atraso na primeira parcela',
        (int) $parcelas[0]['DIAS_ATRASO'] === 30);

    // Rollback: venda + carnê desfeitos juntos não deixam rastro.
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        'INSERT INTO vendas (cliente_id, descricao, valor_total, entrada, qtd_parcelas, primeira_parcela)
         VALUES (?, ?, 500.00, 0, 2, CURRENT_DATE) RETURNING id'
    );
    $stmt->execute([$clienteId, 'TESTE desfeita']);
    $vendaDesfeita = (int) $stmt->fetchColumn();
    $pdo->prepare('EXECUTE PROCEDURE gerar_parcelas(?)')->execute([$vendaDesfeita]);
    $pdo->rollBack();
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
    $restou = (int) conectarTeste()->query(
        "SELECT COUNT(*) FROM vendas WHERE id = $vendaDesfeita"
    )->fetchColumn();
    caso('venda desfeita não deixa venda nem parcelas (rollback)', $restou === 0);

    caso('CHECK do banco recusa entrada maior ou igual ao total',
        (function () use ($pdo, $clienteId) {
            try {
                $pdo->prepare(
                    'INSERT INTO vendas (cliente_id, descricao, valor_total, entrada, qtd_parcelas, primeira_parcela)
                     VALUES (?, ?, 100.00, 100.00, 1, CURRENT_DATE)'
                )->execute([$clienteId, 'TESTE inválida']);
                return false;
            } catch (PDOException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return true;
            }
        })());

    // --- Busca longa não estoura o LIKE (CAST no termo) ---------------
    caso('busca com 100 caracteres não estoura o LIKE do Firebird',
        (function () use ($pdo) {
            $termo = '%' . str_repeat('x', 100) . '%';
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM clientes"
                . " WHERE UPPER(nome) LIKE UPPER(CAST(? AS VARCHAR(500))) ESCAPE '\\'"
                . " OR telefone LIKE CAST(? AS VARCHAR(500)) ESCAPE '\\'"
            );
            $stmt->execute([$termo, $termo]);
            return (int) $stmt->fetchColumn() === 0;
        })());

    // --- Concorrência: duas baixas da mesma parcela vencida -----------
    $parcelaId = (int) $parcelas[0]['ID'];
    $processos = [];
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open(
            [PHP_BINARY, __FILE__, 'worker', (string) $parcelaId],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $processos[] = [$proc, $pipes];
    }
    $saidas = [];
    foreach ($processos as [$proc, $pipes]) {
        $saidas[] = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
    if (count(array_filter($saidas, fn ($s) => $s === 'OK')) !== 1) {
        echo '  trabalhadores: ' . implode(' | ', $saidas) . "\n";
    }
    $paga = conectarTeste()->query(
        "SELECT pago_em, valor_pago, multa, juros FROM parcelas WHERE id = $parcelaId"
    )->fetch();
    // 333,33 vencida há 30 dias: multa 6,67 + juros 3,33 = 343,33.
    caso('duas baixas simultâneas: só uma recebe, com multa e juros certos',
        count(array_filter($saidas, fn ($s) => $s === 'OK')) === 1
        && $paga['PAGO_EM'] !== null
        && number_format((float) $paga['MULTA'], 2, '.', '') === '6.67'
        && number_format((float) $paga['JUROS'], 2, '.', '') === '3.33'
        && number_format((float) $paga['VALOR_PAGO'], 2, '.', '') === '343.33');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($clienteId !== null) {
        $pdo->prepare(
            'DELETE FROM parcelas WHERE venda_id IN (SELECT id FROM vendas WHERE cliente_id = ?)'
        )->execute([$clienteId]);
        $pdo->prepare('DELETE FROM vendas WHERE cliente_id = ?')->execute([$clienteId]);
        $pdo->prepare('DELETE FROM clientes WHERE id = ?')->execute([$clienteId]);
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    }
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
