<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $id = isset($_POST['id']) && is_string($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($id > 0) {
        transacao($pdo, function () use ($pdo, $id) {
            $pdo->prepare('DELETE FROM registros WHERE id = ?')->execute([$id]);
        });
        aviso('Registro excluído. Se foi engano, lance de novo em Registrar ponto.');
    }
    header('Location: registros.php');
    exit;
}

$registros = $pdo->query(
    'SELECT FIRST 100 r.*, f.nome AS funcionario
       FROM registros r
       JOIN funcionarios f ON f.id = r.funcionario_id
      ORDER BY r.registrado_em DESC, r.id DESC'
)->fetchAll();
?>
<h1>Registros recentes</h1>
<p class="dica">Os 100 registros mais recentes. Excluir serve para corrigir lançamento errado.</p>

<?php if (!$registros): ?>
  <p class="vazio">Nenhum registro ainda.</p>
<?php else: ?>
<table>
  <thead><tr><th>Quando</th><th>Funcionário</th><th>Tipo</th><th>Observação</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($registros as $registro): ?>
    <tr>
      <td><?= dataBr($registro['REGISTRADO_EM']) ?> às <?= substr($registro['REGISTRADO_EM'], 11, 5) ?></td>
      <td><?= e($registro['FUNCIONARIO']) ?></td>
      <td><?= e(rotuloTipo($registro['TIPO'])) ?></td>
      <td><?= e($registro['OBSERVACAO'] ?? '-') ?></td>
      <td class="acoes">
        <form method="post" onsubmit="return confirm('Excluir esse registro?')">
          <?= campoCsrf() ?>
          <input type="hidden" name="id" value="<?= (int) $registro['ID'] ?>">
          <button type="submit" class="botao-excluir">Excluir</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
