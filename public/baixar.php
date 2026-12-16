<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $pdo->prepare(
    'SELECT p.*, encargo_atraso(p.valor, p.vencimento, CURRENT_DATE) AS encargo
       FROM vw_parcelas p WHERE p.id = ?'
);
$stmt->execute([$id]);
$parcela = $stmt->fetch();
if (!$parcela) {
    http_response_code(404);
    exit('Parcela não encontrada.');
}
if (!empty($parcela['PAGO_EM'])) {
    aviso('Essa parcela já foi paga em ' . dataBr($parcela['PAGO_EM']) . '.');
    header('Location: venda_detalhe.php?id=' . (int) $parcela['VENDA_ID']);
    exit;
}

$valor      = (float) $parcela['VALOR'];
$encargo    = (float) $parcela['ENCARGO'];
$multa      = $encargo > 0 ? round($valor * 0.02, 2) : 0.0;
$juros      = round($encargo - $multa, 2);
$totalHoje  = round($valor + $encargo, 2);
$diasAtraso = max(0, (int) $parcela['DIAS_ATRASO']);

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $forma = campo($_POST, 'forma');

    if (!in_array($forma, ['Dinheiro', 'Pix', 'Cartão', 'Outro'], true)) {
        $erro = 'Escolha a forma de pagamento.';
    } else {
        // Recalcula o encargo dentro da transação, com a linha travada:
        // se outra pessoa já baixou essa parcela, a segunda baixa falha.
        $baixou = false;
        transacao($pdo, function () use ($pdo, $id, $forma, &$baixou) {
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
            $valorAtual   = (float) $atual['VALOR'];
            $encargoAtual = (float) $atual['ENCARGO'];
            $multaAtual   = $encargoAtual > 0 ? round($valorAtual * 0.02, 2) : 0.0;

            $stmt = $pdo->prepare(
                'UPDATE parcelas
                    SET pago_em = CURRENT_DATE, valor_pago = ?, multa = ?, juros = ?, forma = ?
                  WHERE id = ?'
            );
            $stmt->execute([
                round($valorAtual + $encargoAtual, 2),
                $multaAtual,
                round($encargoAtual - $multaAtual, 2),
                $forma,
                $id,
            ]);
            $baixou = true;
        });

        if ($baixou) {
            aviso('Parcela recebida. Obrigado!');
        } else {
            aviso('Essa parcela já tinha sido baixada.');
        }
        header('Location: venda_detalhe.php?id=' . (int) $parcela['VENDA_ID']);
        exit;
    }
}
?>
<h1>Receber parcela <?= (int) $parcela['NUMERO'] ?>/<?= (int) $parcela['QTD_PARCELAS'] ?></h1>
<p class="resumo">
  <strong><?= e($parcela['CLIENTE']) ?></strong> — <?= e($parcela['VENDA']) ?><br>
  Vencimento: <?= dataBr($parcela['VENCIMENTO']) ?>
  <?php if ($diasAtraso > 0): ?>
    <span class="selo vencida"><?= $diasAtraso ?> dia(s) de atraso</span>
  <?php endif; ?>
</p>

<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<table class="conta">
  <tbody>
    <tr><td>Valor da parcela</td><td class="num"><?= dinheiro($valor) ?></td></tr>
    <?php if ($encargo > 0): ?>
    <tr><td>Multa de 2%</td><td class="num"><?= dinheiro($multa) ?></td></tr>
    <tr><td>Juros de 1% ao mês (<?= $diasAtraso ?> dias)</td><td class="num"><?= dinheiro($juros) ?></td></tr>
    <?php endif; ?>
    <tr class="total"><td>Total a receber hoje</td><td class="num"><?= dinheiro($totalHoje) ?></td></tr>
  </tbody>
</table>

<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <label>Forma de pagamento
    <select name="forma" required>
      <option value="">Escolha...</option>
      <option>Dinheiro</option>
      <option>Pix</option>
      <option>Cartão</option>
      <option>Outro</option>
    </select>
  </label>
  <div class="botoes">
    <button type="submit" class="botao">Confirmar recebimento</button>
    <a href="venda_detalhe.php?id=<?= (int) $parcela['VENDA_ID'] ?>">Cancelar</a>
  </div>
</form>

<?php require __DIR__ . '/_fim.php'; ?>
