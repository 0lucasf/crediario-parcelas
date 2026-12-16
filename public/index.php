<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$resumo = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN pago_em IS NULL AND vencimento < CURRENT_DATE THEN valor ELSE 0 END), 0) AS vencido,
        SUM(CASE WHEN pago_em IS NULL AND vencimento < CURRENT_DATE THEN 1 ELSE 0 END) AS qtd_vencidas,
        COALESCE(SUM(CASE WHEN pago_em IS NULL
                           AND EXTRACT(YEAR FROM vencimento) = EXTRACT(YEAR FROM CURRENT_DATE)
                           AND EXTRACT(MONTH FROM vencimento) = EXTRACT(MONTH FROM CURRENT_DATE)
                          THEN valor ELSE 0 END), 0) AS a_receber_mes,
        COALESCE(SUM(CASE WHEN pago_em IS NULL THEN valor ELSE 0 END), 0) AS total_aberto
     FROM parcelas"
)->fetch();

$proximas = $pdo->query(
    'SELECT FIRST 10 * FROM vw_parcelas
      WHERE pago_em IS NULL
      ORDER BY vencimento, cliente'
)->fetchAll();
?>
<h1>Painel do crediário</h1>

<section class="cartoes">
  <div class="cartao vermelho">
    <span class="numero"><?= dinheiro((float) $resumo['VENCIDO']) ?></span>
    <span>em <?= (int) ($resumo['QTD_VENCIDAS'] ?? 0) ?> parcela(s) vencida(s)</span>
  </div>
  <div class="cartao">
    <span class="numero"><?= dinheiro((float) $resumo['A_RECEBER_MES']) ?></span>
    <span>a receber neste mês</span>
  </div>
  <div class="cartao">
    <span class="numero"><?= dinheiro((float) $resumo['TOTAL_ABERTO']) ?></span>
    <span>total em aberto no crediário</span>
  </div>
</section>

<h2>Próximos vencimentos</h2>
<?php if (!$proximas): ?>
  <p class="vazio">Nenhuma parcela em aberto. <a href="venda_form.php">Registrar uma venda</a>.</p>
<?php else: ?>
<table>
  <thead><tr><th>Vencimento</th><th>Cliente</th><th>Compra</th><th>Parcela</th><th>Situação</th><th class="num">Valor</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($proximas as $parcela): [$classe, $rotulo] = situacaoParcela($parcela); ?>
    <tr>
      <td><?= dataBr($parcela['VENCIMENTO']) ?></td>
      <td><?= e($parcela['CLIENTE']) ?></td>
      <td><?= e($parcela['VENDA']) ?></td>
      <td><?= (int) $parcela['NUMERO'] ?>/<?= (int) $parcela['QTD_PARCELAS'] ?></td>
      <td><span class="selo <?= $classe ?>"><?= e($rotulo) ?></span></td>
      <td class="num"><?= dinheiro((float) $parcela['VALOR']) ?></td>
      <td class="acoes"><a href="baixar.php?id=<?= (int) $parcela['ID'] ?>">Receber</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_fim.php'; ?>
