<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$clientes = $pdo->query('SELECT id, nome FROM clientes ORDER BY nome')->fetchAll();

$erro = '';
$valores = [
    'cliente_id' => '', 'descricao' => '', 'valor_total' => '',
    'entrada' => '0', 'qtd_parcelas' => '10',
    'primeira_parcela' => (new DateTimeImmutable('+1 month'))->format('Y-m-d'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    foreach (array_keys($valores) as $campoNome) {
        $valores[$campoNome] = campo($_POST, $campoNome);
    }

    $clienteId = (int) $valores['cliente_id'];
    $total     = lerValor($valores['valor_total']);
    $entrada   = $valores['entrada'] === '' ? 0.0 : lerValor($valores['entrada']);
    $qtd       = lerQuantidade($valores['qtd_parcelas']);
    $primeira  = DateTimeImmutable::createFromFormat('Y-m-d', $valores['primeira_parcela']);

    $stmt = $pdo->prepare('SELECT id FROM clientes WHERE id = ?');
    $stmt->execute([$clienteId]);

    if (!$stmt->fetch()) {
        $erro = 'Escolha o cliente.';
    } elseif ($valores['descricao'] === '' || tamanho($valores['descricao']) > 160) {
        $erro = 'Descreva o que foi vendido (até 160 caracteres).';
    } elseif ($total === null || $total <= 0 || $total > 999999) {
        $erro = 'Informe o valor total da venda, por exemplo 3599,00 (até R$ 999.999,00).';
    } elseif ($entrada === null || $entrada < 0) {
        $erro = 'A entrada não pode ser negativa.';
    } elseif ($entrada >= $total) {
        $erro = 'A entrada precisa ser menor que o valor total (senão não é crediário).';
    } elseif ($qtd === null || $qtd > 24) {
        $erro = 'A quantidade de parcelas vai de 1 a 24.';
    } elseif (!$primeira || $primeira->format('Y-m-d') !== $valores['primeira_parcela']) {
        $erro = 'Informe a data da primeira parcela.';
    } elseif (!cabeNasParcelas($total, $entrada, $qtd)) {
        // Antes do token único: recusado aqui, o usuário corrige e
        // reenvia o mesmo formulário sem cair no aviso de duplicado.
        $erro = 'O valor financiado (total menos a entrada) precisa ser de pelo menos '
            . dinheiro($qtd / 100) . ' para ' . $qtd . ' parcela(s) — no mínimo '
            . 'R$ 0,01 por parcela. Diminua a entrada ou a quantidade de parcelas.';
    } elseif (!conferirTokenUnico()) {
        $erro = 'Essa venda já foi registrada. Veja a lista de vendas.';
    } else {
        // A venda e as parcelas nascem juntas: quem monta o carnê é a
        // procedure gerar_parcelas, dentro do banco.
        $vendaId = null;
        transacao($pdo, function () use ($pdo, $clienteId, $valores, $total, $entrada, $qtd, &$vendaId) {
            $stmt = $pdo->prepare(
                'INSERT INTO vendas (cliente_id, descricao, valor_total, entrada, qtd_parcelas, primeira_parcela)
                 VALUES (?, ?, ?, ?, ?, ?) RETURNING id'
            );
            $stmt->execute([$clienteId, $valores['descricao'], $total, $entrada, $qtd, $valores['primeira_parcela']]);
            $vendaId = (int) $stmt->fetchColumn();
            $pdo->prepare('EXECUTE PROCEDURE gerar_parcelas(?)')->execute([$vendaId]);
        });
        aviso('Venda registrada e carnê gerado.');
        header('Location: venda_detalhe.php?id=' . $vendaId);
        exit;
    }
}
?>
<h1>Nova venda no crediário</h1>
<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<?php if (!$clientes): ?>
  <p class="vazio">Nenhum cliente cadastrado. <a href="cliente_form.php">Cadastre um cliente</a> antes da venda.</p>
<?php else: ?>
<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <input type="hidden" name="token_unico" value="<?= tokenUnico() ?>">
  <label>Cliente
    <select name="cliente_id" required>
      <option value="">Escolha...</option>
      <?php foreach ($clientes as $cliente): ?>
        <option value="<?= (int) $cliente['ID'] ?>" <?= $valores['cliente_id'] === (string) $cliente['ID'] ? 'selected' : '' ?>>
          <?= e($cliente['NOME']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>O que foi vendido
    <input type="text" name="descricao" maxlength="160" required value="<?= e($valores['descricao']) ?>" placeholder="Ex.: Geladeira frost free 375L">
  </label>
  <label>Valor total (R$)
    <input type="text" name="valor_total" inputmode="decimal" required value="<?= e($valores['valor_total']) ?>" placeholder="3599,00">
  </label>
  <label>Entrada (R$, pode ser zero)
    <input type="text" name="entrada" inputmode="decimal" value="<?= e($valores['entrada']) ?>">
  </label>
  <label>Quantidade de parcelas (1 a 24)
    <input type="number" name="qtd_parcelas" min="1" max="24" step="1" required value="<?= e($valores['qtd_parcelas']) ?>">
  </label>
  <label>Vencimento da primeira parcela
    <input type="date" name="primeira_parcela" required value="<?= e($valores['primeira_parcela']) ?>">
  </label>
  <p class="dica">As demais parcelas vencem no mesmo dia dos meses seguintes.
     Se o valor não dividir certinho, a sobra dos centavos vai na última parcela.</p>
  <div class="botoes">
    <button type="submit" class="botao">Registrar venda e gerar carnê</button>
    <a href="vendas.php">Cancelar</a>
  </div>
</form>
<?php endif; ?>

<?php require __DIR__ . '/_fim.php'; ?>
