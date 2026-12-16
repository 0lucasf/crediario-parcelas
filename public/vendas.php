<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$vendas = $pdo->query(
    "SELECT v.*, c.nome AS cliente,
            (SELECT COUNT(*) FROM parcelas p WHERE p.venda_id = v.id AND p.pago_em IS NOT NULL) AS pagas,
            (SELECT COALESCE(SUM(p.valor), 0) FROM parcelas p
              WHERE p.venda_id = v.id AND p.pago_em IS NULL) AS em_aberto,
            (SELECT COUNT(*) FROM parcelas p
              WHERE p.venda_id = v.id AND p.pago_em IS NULL
                AND p.vencimento < CURRENT_DATE) AS vencidas
       FROM vendas v
       JOIN clientes c ON c.id = v.cliente_id
      ORDER BY v.criado_em DESC, v.id DESC"
)->fetchAll();
?>
<h1>Vendas no crediário</h1>
<p><a class="botao" href="venda_form.php">Nova venda</a></p>

<?php if (!$vendas): ?>
  <p class="vazio">Nenhuma venda registrada ainda.</p>
<?php else: ?>
<table>
  <thead><tr><th>Cliente</th><th>Compra</th><th class="num">Total</th><th class="num">Entrada</th><th>Parcelas</th><th class="num">Em aberto</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($vendas as $venda): ?>
    <tr>
      <td><?= e($venda['CLIENTE']) ?></td>
      <td><?= e($venda['DESCRICAO']) ?>
        <?php if ((int) $venda['VENCIDAS'] > 0): ?>
          <span class="selo vencida"><?= (int) $venda['VENCIDAS'] ?> vencida(s)</span>
        <?php endif; ?>
      </td>
      <td class="num"><?= dinheiro((float) $venda['VALOR_TOTAL']) ?></td>
      <td class="num"><?= dinheiro((float) $venda['ENTRADA']) ?></td>
      <td><?= (int) $venda['PAGAS'] ?>/<?= (int) $venda['QTD_PARCELAS'] ?> pagas</td>
      <td class="num"><?= dinheiro((float) $venda['EM_ABERTO']) ?></td>
      <td class="acoes"><a href="venda_detalhe.php?id=<?= (int) $venda['ID'] ?>">Carnê</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_fim.php'; ?>
