<?php
require __DIR__ . '/_topo.php';
$pdo = conectar();

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$cliente = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
    $stmt->execute([$id]);
    $cliente = $stmt->fetch() ?: null;
    if (!$cliente) {
        http_response_code(404);
        exit('Cliente não encontrado.');
    }
}

$erro = '';
$valores = [
    'nome'     => $cliente['NOME'] ?? '',
    'telefone' => $cliente['TELEFONE'] ?? '',
    'endereco' => $cliente['ENDERECO'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    foreach (array_keys($valores) as $campoNome) {
        $valores[$campoNome] = campo($_POST, $campoNome);
    }

    if ($valores['nome'] === '') {
        $erro = 'Informe o nome do cliente.';
    } elseif (tamanho($valores['nome']) > 100 || tamanho($valores['telefone']) > 20 || tamanho($valores['endereco']) > 160) {
        $erro = 'Algum campo passou do tamanho permitido.';
    } elseif (!$cliente && !conferirTokenUnico()) {
        $erro = 'Esse cadastro já foi enviado. Veja a lista de clientes.';
    } else {
        transacao($pdo, function () use ($pdo, $cliente, $valores, $id) {
            if ($cliente) {
                $stmt = $pdo->prepare('UPDATE clientes SET nome = ?, telefone = ?, endereco = ? WHERE id = ?');
                $stmt->execute([$valores['nome'], $valores['telefone'] ?: null, $valores['endereco'] ?: null, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO clientes (nome, telefone, endereco) VALUES (?, ?, ?)');
                $stmt->execute([$valores['nome'], $valores['telefone'] ?: null, $valores['endereco'] ?: null]);
            }
        });
        aviso($cliente ? 'Cliente atualizado.' : 'Cliente cadastrado.');
        header('Location: clientes.php');
        exit;
    }
}
?>
<h1><?= $cliente ? 'Editar cliente' : 'Novo cliente' ?></h1>
<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <?php if (!$cliente): ?><input type="hidden" name="token_unico" value="<?= tokenUnico() ?>"><?php endif; ?>
  <label>Nome completo
    <input type="text" name="nome" maxlength="100" required value="<?= e($valores['nome']) ?>">
  </label>
  <label>Telefone / WhatsApp
    <input type="text" name="telefone" maxlength="20" value="<?= e($valores['telefone']) ?>" placeholder="(87) 98xxx-xxxx">
  </label>
  <label>Endereço
    <input type="text" name="endereco" maxlength="160" value="<?= e($valores['endereco']) ?>">
  </label>
  <div class="botoes">
    <button type="submit" class="botao">Salvar</button>
    <a href="clientes.php">Cancelar</a>
  </div>
</form>

<?php require __DIR__ . '/_fim.php'; ?>
