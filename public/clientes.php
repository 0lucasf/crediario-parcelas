<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$busca = campo($_GET, 'busca');
$sql = "SELECT c.*,
               (SELECT COUNT(*) FROM vendas v WHERE v.cliente_id = c.id) AS compras,
               (SELECT COALESCE(SUM(p.valor), 0) FROM parcelas p
                  JOIN vendas v ON v.id = p.venda_id
                 WHERE v.cliente_id = c.id AND p.pago_em IS NULL) AS em_aberto,
               (SELECT COUNT(*) FROM parcelas p
                  JOIN vendas v ON v.id = p.venda_id
                 WHERE v.cliente_id = c.id AND p.pago_em IS NULL
                   AND p.vencimento < CURRENT_DATE) AS vencidas
          FROM clientes c";
$params = [];
if ($busca !== '') {
    $termo = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca) . '%';
    // CAST no termo: sem ele o Firebird infere o tamanho do parâmetro
    // pela menor coluna (telefone, VARCHAR(20)) e busca mais longa que
    // isso estoura com erro de truncamento em vez de só não achar nada.
    $sql .= " WHERE UPPER(c.nome) LIKE UPPER(CAST(? AS VARCHAR(500))) ESCAPE '\\'"
        . " OR c.telefone LIKE CAST(? AS VARCHAR(500)) ESCAPE '\\'";
    $params = [$termo, $termo];
}
$sql .= ' ORDER BY c.nome';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$clientes = $stmt->fetchAll();
?>
<h1>Clientes</h1>
<form method="get" class="filtros">
  <label>Buscar por nome ou telefone
    <input type="search" name="busca" value="<?= e($busca) ?>">
  </label>
  <button type="submit" class="botao secundario">Buscar</button>
  <a class="botao" href="cliente_form.php">Novo cliente</a>
</form>

<?php if (!$clientes): ?>
  <p class="vazio">Nenhum cliente encontrado.</p>
<?php else: ?>
<table>
  <thead><tr><th>Cliente</th><th>Telefone</th><th class="num">Compras</th><th class="num">Em aberto</th><th>Situação</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($clientes as $cliente): ?>
    <tr>
      <td><?= e($cliente['NOME']) ?></td>
      <td><?= e($cliente['TELEFONE'] ?? '-') ?></td>
      <td class="num"><?= (int) $cliente['COMPRAS'] ?></td>
      <td class="num"><?= dinheiro((float) $cliente['EM_ABERTO']) ?></td>
      <td>
        <?php if ((int) $cliente['VENCIDAS'] > 0): ?>
          <span class="selo vencida"><?= (int) $cliente['VENCIDAS'] ?> parcela(s) vencida(s)</span>
        <?php else: ?>
          <span class="selo aberta">Em dia</span>
        <?php endif; ?>
      </td>
      <td class="acoes"><a href="cliente_form.php?id=<?= (int) $cliente['ID'] ?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_fim.php'; ?>
