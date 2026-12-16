<?php
require_once __DIR__ . '/../app/conexao.php';
require_once __DIR__ . '/../app/funcoes.php';
exigirLogin();
$pagina = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Crediário da Loja</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="topo">
  <div class="marca">Crediário da Loja</div>
  <nav>
    <a href="index.php" class="<?= $pagina === 'index.php' ? 'ativo' : '' ?>">Painel</a>
    <a href="vendas.php" class="<?= str_starts_with($pagina, 'venda') ? 'ativo' : '' ?>">Vendas</a>
    <a href="clientes.php" class="<?= str_starts_with($pagina, 'cliente') ? 'ativo' : '' ?>">Clientes</a>
    <a href="inadimplentes.php" class="<?= $pagina === 'inadimplentes.php' ? 'ativo' : '' ?>">Inadimplentes</a>
    <form method="post" action="sair.php" class="sair">
      <?= campoCsrf() ?>
      <button type="submit">Sair</button>
    </form>
  </nav>
</header>
<main>
<?php mostrarAviso(); ?>
