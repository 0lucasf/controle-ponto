<?php
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/funcoes.php';
exigirLogin();
$pagina = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Controle de Ponto</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="topo">
  <div class="marca">Controle de Ponto</div>
  <nav>
    <a href="index.php" class="<?= $pagina === 'index.php' ? 'ativo' : '' ?>">Hoje</a>
    <a href="registrar.php" class="<?= $pagina === 'registrar.php' ? 'ativo' : '' ?>">Registrar ponto</a>
    <a href="funcionarios.php" class="<?= str_starts_with($pagina, 'funcionario') ? 'ativo' : '' ?>">Funcionários</a>
    <a href="relatorio.php" class="<?= $pagina === 'relatorio.php' ? 'ativo' : '' ?>">Relatório do mês</a>
    <a href="registros.php" class="<?= $pagina === 'registros.php' ? 'ativo' : '' ?>">Registros</a>
    <form method="post" action="sair.php" class="sair">
      <?= campoCsrf() ?>
      <button type="submit">Sair</button>
    </form>
  </nav>
</header>
<main>
<?php mostrarAviso(); ?>
