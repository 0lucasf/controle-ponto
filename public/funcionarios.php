<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$funcionarios = $pdo->query(
    'SELECT * FROM funcionarios ORDER BY ativo DESC, nome'
)->fetchAll();
?>
<h1>Funcionários</h1>
<p><a class="botao" href="funcionario_form.php">Novo funcionário</a></p>

<?php if (!$funcionarios): ?>
  <p class="vazio">Nenhum funcionário cadastrado ainda.</p>
<?php else: ?>
<table>
  <thead><tr><th>Nome</th><th>Cargo</th><th>Horário de entrada</th><th>Jornada</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($funcionarios as $f): ?>
    <tr class="<?= (int) $f['ATIVO'] === 1 ? '' : 'inativo' ?>">
      <td><?= e($f['NOME']) ?><?= (int) $f['ATIVO'] === 1 ? '' : ' (inativo)' ?></td>
      <td><?= e($f['CARGO'] ?? '-') ?></td>
      <td><?= horaCurta($f['HORARIO_ENTRADA']) ?></td>
      <td><?= formatarMinutos((int) $f['JORNADA_MIN']) ?> por dia</td>
      <td class="acoes">
        <a href="relatorio.php?funcionario=<?= (int) $f['ID'] ?>">Relatório</a> ·
        <a href="funcionario_form.php?id=<?= (int) $f['ID'] ?>">Editar</a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
