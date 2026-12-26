<?php
/**
 * Regressão do carnê: nenhuma parcela pode sair R$ 0,00 e a soma das
 * parcelas tem que ser exatamente o valor financiado.
 *
 * Precisa do config.php apontando para um banco criado pelo
 * database.sql (com pelo menos um cliente). Cada caso roda numa
 * transação desfeita no fim, então nada fica gravado.
 *
 * Rodar: php tests/teste_parcelas.php
 */

require __DIR__ . '/../app/funcoes.php';
require __DIR__ . '/../app/conexao.php';

$ok = 0;
$falhas = [];

function conferir(bool $condicao, string $descricao): void
{
    global $ok, $falhas;
    if ($condicao) {
        $ok++;
        echo "ok - $descricao\n";
    } else {
        $falhas[] = $descricao;
        echo "FALHOU - $descricao\n";
    }
}

/** "333.33" do banco -> 33333 centavos, sem passar por float. */
function emCentavos(string $valor): int
{
    $negativo = str_starts_with($valor, '-');
    [$reais, $centavos] = array_pad(explode('.', trim($valor, '-')), 2, '0');
    $total = (int) $reais * 100 + (int) str_pad(substr($centavos, 0, 2), 2, '0');
    return $negativo ? -$total : $total;
}

// --- regra da tela (cabeNasParcelas) ---
conferir(cabeNasParcelas(1000.00, 0.0, 3), 'tela: 1000,00 em 3x cabe');
conferir(!cabeNasParcelas(0.01, 0.0, 3), 'tela: 0,01 em 3x não cabe');
conferir(!cabeNasParcelas(0.02, 0.0, 3), 'tela: 0,02 em 3x não cabe');
conferir(cabeNasParcelas(0.03, 0.0, 3), 'tela: 0,03 em 3x cabe (fronteira)');
conferir(cabeNasParcelas(0.01, 0.0, 1), 'tela: 0,01 em 1x cabe');
conferir(!cabeNasParcelas(100.00, 99.99, 3), 'tela: entrada deixa 0,01 em 3x, não cabe');
conferir(cabeNasParcelas(100.00, 99.97, 3), 'tela: entrada deixa 0,03 em 3x, cabe');
conferir(!cabeNasParcelas(0.23, 0.0, 24), 'tela: 0,23 em 24x não cabe');
conferir(cabeNasParcelas(0.24, 0.0, 24), 'tela: 0,24 em 24x cabe (fronteira)');

// --- banco: procedure gerar_parcelas + CHECKs ---
if (!file_exists(__DIR__ . '/../config.php')) {
    echo "Falta o config.php; copie o config.example.php e ajuste o banco.\n";
    exit(1);
}
$pdo = conectar();
$clienteId = $pdo->query('SELECT MIN(id) FROM clientes')->fetchColumn();
if (!$clienteId) {
    echo "Sem cliente no banco; crie o banco pelo database.sql antes.\n";
    exit(1);
}
$vendasAntes = (int) $pdo->query('SELECT COUNT(*) FROM vendas')->fetchColumn();
if ($pdo->inTransaction()) {
    $pdo->commit(); // fecha a transação das leituras acima
}

/**
 * Registra a venda e gera o carnê dentro de uma transação desfeita
 * no fim. Retorna as parcelas em centavos, ou null se o banco
 * recusou (CHECK ou exceção da procedure).
 */
function gerarCarne(PDO $pdo, int $clienteId, string $total, string $entrada, int $qtd): ?array
{
    // PDO_Firebird: sem desligar o autocommit, cada statement é
    // confirmado na hora e o rollBack() não desfaz nada.
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO vendas (cliente_id, descricao, valor_total, entrada, qtd_parcelas, primeira_parcela)
             VALUES (?, ?, ?, ?, ?, DATE \'2027-02-10\') RETURNING id'
        );
        $stmt->execute([$clienteId, 'Teste de parcelas', $total, $entrada, $qtd]);
        $vendaId = (int) $stmt->fetchColumn();
        $pdo->prepare('EXECUTE PROCEDURE gerar_parcelas(?)')->execute([$vendaId]);
        $valores = $pdo->query(
            "SELECT valor FROM parcelas WHERE venda_id = $vendaId ORDER BY numero"
        )->fetchAll(PDO::FETCH_COLUMN);
        $pdo->rollBack();
        $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
        return array_map(fn ($v) => emCentavos((string) $v), $valores);
    } catch (Throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
        return null;
    }
}

$casosAceitos = [
    // [total, entrada, qtd, parcelas esperadas em centavos, descrição]
    ['1000.00', '0', 3, [33333, 33333, 33334], '1000,00 em 3x, sobra na última'],
    ['3599.00', '599.00', 12, array_fill(0, 12, 25000), 'geladeira do exemplo: 3000,00 em 12x'],
    ['0.03', '0', 3, [1, 1, 1], '0,03 em 3x (fronteira)'],
    ['0.01', '0', 1, [1], '0,01 em 1x'],
    ['100.00', '99.97', 3, [1, 1, 1], 'entrada deixa 0,03 em 3x'],
    ['0.24', '0', 24, array_fill(0, 24, 1), '0,24 em 24x (fronteira)'],
    ['999999.00', '0', 24, null, 'teto da tela: 999.999,00 em 24x'],
    // Direto no banco, acima do teto da tela: os centavos em BIGINT
    // não podem estourar (com INTEGER, 21.474.836,48 já quebrava).
    ['21474836.48', '0', 1, [2147483648], 'direto no banco: 21.474.836,48 em 1x'],
    ['9999999999.99', '0', 24, null, 'direto no banco: máximo do DECIMAL(12,2) em 24x'],
];
foreach ($casosAceitos as [$total, $entrada, $qtd, $esperado, $descricao]) {
    $parcelas = gerarCarne($pdo, (int) $clienteId, $total, $entrada, $qtd);
    $financiado = emCentavos($total) - emCentavos($entrada);
    conferir(
        $parcelas !== null
            && count($parcelas) === $qtd
            && min($parcelas) > 0
            && array_sum($parcelas) === $financiado
            && ($esperado === null || $parcelas === $esperado),
        "banco aceita: $descricao"
    );
}

$casosRecusados = [
    ['0.01', '0', 3, '0,01 em 3x'],
    ['0.02', '0', 3, '0,02 em 3x'],
    ['100.00', '99.99', 3, 'entrada deixa 0,01 em 3x'],
    ['0.23', '0', 24, '0,23 em 24x'],
];
foreach ($casosRecusados as [$total, $entrada, $qtd, $descricao]) {
    conferir(
        gerarCarne($pdo, (int) $clienteId, $total, $entrada, $qtd) === null,
        "banco recusa: $descricao (geraria parcela de R\$ 0,00)"
    );
}

$vendasDepois = (int) $pdo->query('SELECT COUNT(*) FROM vendas')->fetchColumn();
conferir($vendasDepois === $vendasAntes, 'transações de teste desfeitas, nada gravado');

$total = $ok + count($falhas);
echo "\n$ok/$total testes passaram.\n";
exit($falhas ? 1 : 0);
