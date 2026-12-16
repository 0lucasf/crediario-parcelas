<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$parcelas = $pdo->query(
    'SELECT p.*, encargo_atraso(p.valor, p.vencimento, CURRENT_DATE) AS encargo
       FROM vw_parcelas p
      WHERE p.pago_em IS NULL AND p.vencimento < CURRENT_DATE
      ORDER BY p.dias_atraso DESC, p.cliente'
)->fetchAll();

$total = 0.0;
foreach ($parcelas as $parcela) {
    $total += (float) $parcela['VALOR'] + (float) $parcela['ENCARGO'];
}
?>
<h1>Inadimplentes</h1>
<p class="resumo">Parcelas vencidas, da mais antiga para a mais nova.
   Total a cobrar hoje, já com multa e juros: <strong><?= dinheiro($total) ?></strong></p>

<?php if (!$parcelas): ?>
  <p class="vazio">Ninguém devendo parcela vencida. </p>
<?php else: ?>
<table>
  <thead><tr><th>Cliente</th><th>Telefone</th><th>Compra</th><th>Parcela</th><th>Vencimento</th><th>Atraso</th><th class="num">Valor hoje</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($parcelas as $parcela): ?>
    <tr>
      <td><?= e($parcela['CLIENTE']) ?></td>
      <td><?= e($parcela['TELEFONE'] ?? '-') ?></td>
      <td><?= e($parcela['VENDA']) ?></td>
      <td><?= (int) $parcela['NUMERO'] ?>/<?= (int) $parcela['QTD_PARCELAS'] ?></td>
      <td><?= dataBr($parcela['VENCIMENTO']) ?></td>
      <td><span class="selo vencida"><?= (int) $parcela['DIAS_ATRASO'] ?> dia(s)</span></td>
      <td class="num"><?= dinheiro((float) $parcela['VALOR'] + (float) $parcela['ENCARGO']) ?></td>
      <td class="acoes"><a href="baixar.php?id=<?= (int) $parcela['ID'] ?>">Receber</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_fim.php'; ?>
