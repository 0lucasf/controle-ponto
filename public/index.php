<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

// Quem já registrou o quê hoje, um funcionário por linha.
$funcionarios = $pdo->query(
    "SELECT f.id, f.nome, f.cargo, f.horario_entrada,
            (SELECT CAST(r.registrado_em AS TIME) FROM registros r
              WHERE r.funcionario_id = f.id AND r.tipo = 'ENTRADA'
                AND CAST(r.registrado_em AS DATE) = CURRENT_DATE) AS entrada,
            (SELECT CAST(r.registrado_em AS TIME) FROM registros r
              WHERE r.funcionario_id = f.id AND r.tipo = 'ALMOCO_SAIDA'
                AND CAST(r.registrado_em AS DATE) = CURRENT_DATE) AS almoco_saida,
            (SELECT CAST(r.registrado_em AS TIME) FROM registros r
              WHERE r.funcionario_id = f.id AND r.tipo = 'ALMOCO_VOLTA'
                AND CAST(r.registrado_em AS DATE) = CURRENT_DATE) AS almoco_volta,
            (SELECT CAST(r.registrado_em AS TIME) FROM registros r
              WHERE r.funcionario_id = f.id AND r.tipo = 'SAIDA'
                AND CAST(r.registrado_em AS DATE) = CURRENT_DATE) AS saida
       FROM funcionarios f
      WHERE f.ativo = 1
      ORDER BY f.nome"
)->fetchAll();

$presentes = 0;
foreach ($funcionarios as $f) {
    if ($f['ENTRADA']) {
        $presentes++;
    }
}
?>
<h1>Ponto de hoje — <?= dataBr(date('Y-m-d')) ?></h1>
<p class="resumo"><?= $presentes ?> de <?= count($funcionarios) ?> funcionário(s) já registraram entrada.
   <a class="botao" href="registrar.php">Registrar ponto</a></p>

<?php if (!$funcionarios): ?>
  <p class="vazio">Nenhum funcionário ativo. <a href="funcionario_form.php">Cadastre o primeiro</a>.</p>
<?php else: ?>
<table>
  <thead><tr><th>Funcionário</th><th>Cargo</th><th>Entrada</th><th>Almoço</th><th>Volta</th><th>Saída</th><th>Situação</th></tr></thead>
  <tbody>
  <?php foreach ($funcionarios as $f): ?>
    <tr>
      <td><?= e($f['NOME']) ?></td>
      <td><?= e($f['CARGO'] ?? '-') ?></td>
      <td><?= horaCurta($f['ENTRADA']) ?></td>
      <td><?= horaCurta($f['ALMOCO_SAIDA']) ?></td>
      <td><?= horaCurta($f['ALMOCO_VOLTA']) ?></td>
      <td><?= horaCurta($f['SAIDA']) ?></td>
      <td>
        <?php if (!$f['ENTRADA']): ?>
          <span class="selo falta">Não registrou</span>
        <?php elseif ($f['SAIDA']): ?>
          <span class="selo ok">Dia fechado</span>
        <?php elseif ($f['ALMOCO_SAIDA'] && !$f['ALMOCO_VOLTA']): ?>
          <span class="selo almoco">No almoço</span>
        <?php else: ?>
          <span class="selo trabalhando">Trabalhando</span>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
