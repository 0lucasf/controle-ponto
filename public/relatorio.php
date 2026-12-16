<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$funcionarios = $pdo->query('SELECT id, nome FROM funcionarios ORDER BY nome')->fetchAll();

$funcionarioId = isset($_GET['funcionario']) && is_string($_GET['funcionario'])
    ? (int) $_GET['funcionario'] : 0;
$mes = campo($_GET, 'mes') ?: date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
    $mes = date('Y-m');
}
[$ano, $mesNumero] = array_map('intval', explode('-', $mes));

$funcionario = null;
$dias = [];
$resumo = null;
$faltas = 0;

if ($funcionarioId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM funcionarios WHERE id = ?');
    $stmt->execute([$funcionarioId]);
    $funcionario = $stmt->fetch() ?: null;

    if ($funcionario) {
        // Totais calculados pela procedure do banco.
        $stmt = $pdo->prepare('SELECT * FROM resumo_mes(?, ?, ?)');
        $stmt->execute([$funcionarioId, $ano, $mesNumero]);
        $resumo = $stmt->fetch();

        $stmt = $pdo->prepare(
            'SELECT tipo, registrado_em FROM registros
              WHERE funcionario_id = ?
                AND EXTRACT(YEAR FROM registrado_em) = ?
                AND EXTRACT(MONTH FROM registrado_em) = ?
              ORDER BY registrado_em'
        );
        $stmt->execute([$funcionarioId, $ano, $mesNumero]);
        foreach ($stmt->fetchAll() as $registro) {
            $dia = substr($registro['REGISTRADO_EM'], 0, 10);
            $dias[$dia][$registro['TIPO']] = substr($registro['REGISTRADO_EM'], 11, 5);
        }

        // Falta = dia de semana (seg a sex) já passado, sem entrada.
        $primeiro = new DateTimeImmutable("$mes-01");
        $ultimoDia = (int) $primeiro->format('t');
        $hoje = new DateTimeImmutable('today');
        for ($d = 1; $d <= $ultimoDia; $d++) {
            $data = $primeiro->setDate($ano, $mesNumero, $d);
            if ($data >= $hoje) {
                break;
            }
            if ((int) $data->format('N') <= 5 && !isset($dias[$data->format('Y-m-d')]['ENTRADA'])) {
                $faltas++;
            }
        }
    }
}
?>
<h1>Relatório do mês</h1>

<form method="get" class="filtros">
  <label>Funcionário
    <select name="funcionario" required>
      <option value="">Escolha...</option>
      <?php foreach ($funcionarios as $f): ?>
        <option value="<?= (int) $f['ID'] ?>" <?= $funcionarioId === (int) $f['ID'] ? 'selected' : '' ?>>
          <?= e($f['NOME']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Mês
    <input type="month" name="mes" value="<?= e($mes) ?>" required>
  </label>
  <button type="submit" class="botao secundario">Ver relatório</button>
</form>

<?php if ($funcionarioId > 0 && !$funcionario): ?>
  <p class="erro">Funcionário não encontrado.</p>
<?php elseif ($funcionario): ?>
  <h2><?= e($funcionario['NOME']) ?> — <?= e($mes) ?></h2>
  <section class="cartoes">
    <div class="cartao">
      <span class="numero"><?= (int) $resumo['DIAS_TRABALHADOS'] ?></span>
      <span>dia(s) trabalhado(s)</span>
    </div>
    <div class="cartao">
      <span class="numero"><?= formatarMinutos((int) $resumo['MINUTOS_TRABALHADOS']) ?></span>
      <span>horas trabalhadas no mês</span>
    </div>
    <div class="cartao">
      <span class="numero"><?= formatarMinutos((int) $resumo['MINUTOS_EXTRAS']) ?></span>
      <span>de hora extra</span>
    </div>
    <div class="cartao">
      <span class="numero"><?= (int) $resumo['ATRASOS'] ?> / <?= $faltas ?></span>
      <span>atraso(s) / falta(s) em dia de semana</span>
    </div>
  </section>

  <?php if (!$dias): ?>
    <p class="vazio">Nenhum registro nesse mês.</p>
  <?php else: ?>
  <table>
    <thead><tr><th>Dia</th><th>Entrada</th><th>Almoço</th><th>Volta</th><th>Saída</th><th class="num">Trabalhado</th></tr></thead>
    <tbody>
    <?php foreach ($dias as $dia => $registros):
        $trabalhado = null;
        if (isset($registros['ENTRADA'], $registros['SAIDA'])) {
            $inicio = strtotime("$dia {$registros['ENTRADA']}");
            $fim = strtotime("$dia {$registros['SAIDA']}");
            $trabalhado = intdiv($fim - $inicio, 60);
            if (isset($registros['ALMOCO_SAIDA'], $registros['ALMOCO_VOLTA'])) {
                $trabalhado -= intdiv(
                    strtotime("$dia {$registros['ALMOCO_VOLTA']}") - strtotime("$dia {$registros['ALMOCO_SAIDA']}"),
                    60
                );
            }
        }
    ?>
      <tr>
        <td><?= dataBr($dia) ?></td>
        <td><?= e($registros['ENTRADA'] ?? '-') ?></td>
        <td><?= e($registros['ALMOCO_SAIDA'] ?? '-') ?></td>
        <td><?= e($registros['ALMOCO_VOLTA'] ?? '-') ?></td>
        <td><?= e($registros['SAIDA'] ?? '-') ?></td>
        <td class="num"><?= $trabalhado === null ? 'em aberto' : formatarMinutos(max(0, $trabalhado)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
