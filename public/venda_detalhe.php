<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $pdo->prepare(
    'SELECT v.*, c.nome AS cliente, c.telefone, c.endereco
       FROM vendas v JOIN clientes c ON c.id = v.cliente_id
      WHERE v.id = ?'
);
$stmt->execute([$id]);
$venda = $stmt->fetch();
if (!$venda) {
    http_response_code(404);
    exit('Venda não encontrada.');
}

$stmt = $pdo->prepare('SELECT * FROM vw_parcelas WHERE venda_id = ? ORDER BY numero');
$stmt->execute([$id]);
$parcelas = $stmt->fetchAll();

$emAberto = 0.0;
foreach ($parcelas as $parcela) {
    if (empty($parcela['PAGO_EM'])) {
        $emAberto += (float) $parcela['VALOR'];
    }
}
?>
<div class="cabecalho-carne">
  <h1>Carnê — <?= e($venda['DESCRICAO']) ?></h1>
  <button type="button" class="botao secundario nao-imprimir" onclick="window.print()">Imprimir carnê</button>
</div>
<p class="resumo">
  Cliente: <strong><?= e($venda['CLIENTE']) ?></strong>
  <?= $venda['TELEFONE'] ? '· ' . e($venda['TELEFONE']) : '' ?><br>
  Total <?= dinheiro((float) $venda['VALOR_TOTAL']) ?>
  · Entrada <?= dinheiro((float) $venda['ENTRADA']) ?>
  · <?= (int) $venda['QTD_PARCELAS'] ?> parcelas
  · Em aberto: <strong><?= dinheiro($emAberto) ?></strong>
</p>

<table>
  <thead><tr><th>Parcela</th><th>Vencimento</th><th class="num">Valor</th><th>Situação</th><th class="num">Valor pago</th><th>Forma</th><th class="nao-imprimir"></th></tr></thead>
  <tbody>
  <?php foreach ($parcelas as $parcela): [$classe, $rotulo] = situacaoParcela($parcela); ?>
    <tr>
      <td><?= (int) $parcela['NUMERO'] ?>/<?= (int) $parcela['QTD_PARCELAS'] ?></td>
      <td><?= dataBr($parcela['VENCIMENTO']) ?></td>
      <td class="num"><?= dinheiro((float) $parcela['VALOR']) ?></td>
      <td><span class="selo <?= $classe ?>"><?= e($rotulo) ?></span></td>
      <td class="num"><?= $parcela['VALOR_PAGO'] !== null ? dinheiro((float) $parcela['VALOR_PAGO']) : '-' ?></td>
      <td><?= e($parcela['FORMA'] ?? '-') ?></td>
      <td class="acoes nao-imprimir">
        <?php if (empty($parcela['PAGO_EM'])): ?>
          <a href="baixar.php?id=<?= (int) $parcela['ID'] ?>">Receber</a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="dica nao-imprimir"><a href="vendas.php">Voltar às vendas</a></p>

<?php require __DIR__ . '/_fim.php'; ?>
