<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$funcionarios = $pdo->query(
    'SELECT id, nome, cargo FROM funcionarios WHERE ativo = 1 ORDER BY nome'
)->fetchAll();

$erro = '';
$valores = [
    'funcionario_id' => '',
    'tipo'           => 'ENTRADA',
    'data'           => date('Y-m-d'),
    'hora'           => date('H:i'),
    'observacao'     => '',
];

// Ordem natural do dia: o que pode vir depois de cada registro.
$proximos = [
    ''             => ['ENTRADA'],
    'ENTRADA'      => ['ALMOCO_SAIDA', 'SAIDA'],
    'ALMOCO_SAIDA' => ['ALMOCO_VOLTA'],
    'ALMOCO_VOLTA' => ['SAIDA'],
    'SAIDA'        => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    foreach (array_keys($valores) as $campoNome) {
        $valores[$campoNome] = campo($_POST, $campoNome);
    }

    $funcionarioId = (int) $valores['funcionario_id'];
    $quando = DateTimeImmutable::createFromFormat('Y-m-d H:i', $valores['data'] . ' ' . $valores['hora']);

    $stmt = $pdo->prepare('SELECT id, nome FROM funcionarios WHERE id = ? AND ativo = 1');
    $stmt->execute([$funcionarioId]);
    $funcionario = $stmt->fetch();

    if (!$funcionario) {
        $erro = 'Escolha um funcionário ativo.';
    } elseif (!in_array($valores['tipo'], ['ENTRADA', 'ALMOCO_SAIDA', 'ALMOCO_VOLTA', 'SAIDA'], true)) {
        $erro = 'Tipo de registro inválido.';
    } elseif (!$quando || $quando->format('Y-m-d H:i') !== $valores['data'] . ' ' . $valores['hora']) {
        $erro = 'Informe data e hora válidas.';
    } elseif ($quando > new DateTimeImmutable('+5 minutes')) {
        $erro = 'Não dá para registrar ponto no futuro.';
    } elseif (tamanho($valores['observacao']) > 255) {
        $erro = 'A observação pode ter no máximo 255 caracteres.';
    } else {
        // Confere a sequência do dia dentro da transação. A trigger do
        // banco também recusa o mesmo tipo duas vezes no mesmo dia.
        try {
            $problema = null;
            transacao($pdo, function () use ($pdo, $funcionarioId, $valores, $quando, $proximos, &$problema) {
                // Trava a linha do funcionário: dois registros ao mesmo
                // tempo para a mesma pessoa entram em fila, e o segundo
                // confere a sequência já com o primeiro gravado. Sem a
                // trava, os dois liam o mesmo "último registro" e a
                // trigger anti-duplicado (que lê sem travar) podia não
                // enxergar o registro ainda não confirmado do outro.
                $trava = $pdo->prepare(
                    'SELECT id FROM funcionarios WHERE id = ? WITH LOCK'
                );
                $trava->execute([$funcionarioId]);
                $trava->fetchColumn(); // sem ler a linha, a trava não pega

                $stmt = $pdo->prepare(
                    'SELECT tipo, registrado_em FROM registros
                      WHERE funcionario_id = ? AND CAST(registrado_em AS DATE) = ?
                      ORDER BY registrado_em'
                );
                $stmt->execute([$funcionarioId, $valores['data']]);
                $doDia = $stmt->fetchAll();

                $ultimo = $doDia ? end($doDia)['TIPO'] : '';
                if (!in_array($valores['tipo'], $proximos[$ultimo], true)) {
                    $problema = $ultimo === 'SAIDA'
                        ? 'Esse funcionário já fechou o dia (saída registrada).'
                        : 'Fora de ordem: depois de "' . ($ultimo ? rotuloTipo($ultimo) : 'nada') .
                          '" o próximo registro é ' .
                          implode(' ou ', array_map('rotuloTipo', $proximos[$ultimo])) . '.';
                    return;
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO registros (funcionario_id, tipo, registrado_em, observacao)
                     VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([
                    $funcionarioId,
                    $valores['tipo'],
                    $quando->format('Y-m-d H:i:s'),
                    $valores['observacao'] ?: null,
                ]);
            });

            if ($problema) {
                $erro = $problema;
            } else {
                aviso(rotuloTipo($valores['tipo']) . ' de ' . $funcionario['NOME'] . ' registrada às ' . $valores['hora'] . '.');
                header('Location: index.php');
                exit;
            }
        } catch (Throwable $ex) {
            if (str_contains($ex->getMessage(), 'EX_PONTO_DUPLICADO') || str_contains($ex->getMessage(), 'ja foi registrado')) {
                $erro = 'Esse tipo de ponto já foi registrado nesse dia.';
            } else {
                throw $ex;
            }
        }
    }
}
?>
<h1>Registrar ponto</h1>
<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<?php if (!$funcionarios): ?>
  <p class="vazio">Nenhum funcionário ativo. <a href="funcionario_form.php">Cadastre um funcionário</a> primeiro.</p>
<?php else: ?>
<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <label>Funcionário
    <select name="funcionario_id" required>
      <option value="">Escolha...</option>
      <?php foreach ($funcionarios as $f): ?>
        <option value="<?= (int) $f['ID'] ?>" <?= $valores['funcionario_id'] === (string) $f['ID'] ? 'selected' : '' ?>>
          <?= e($f['NOME']) ?><?= $f['CARGO'] ? ' — ' . e($f['CARGO']) : '' ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Tipo de registro
    <select name="tipo" required>
      <?php foreach (['ENTRADA', 'ALMOCO_SAIDA', 'ALMOCO_VOLTA', 'SAIDA'] as $tipo): ?>
        <option value="<?= $tipo ?>" <?= $valores['tipo'] === $tipo ? 'selected' : '' ?>><?= rotuloTipo($tipo) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Data
    <input type="date" name="data" required value="<?= e($valores['data']) ?>">
  </label>
  <label>Hora
    <input type="time" name="hora" required value="<?= e($valores['hora']) ?>">
  </label>
  <label>Observação (opcional)
    <input type="text" name="observacao" maxlength="255" value="<?= e($valores['observacao']) ?>" placeholder="Ex.: esqueceu de registrar na hora">
  </label>
  <p class="dica">A ordem do dia é entrada → almoço → volta → saída.
     Dá para lançar um registro esquecido de outro dia, só não no futuro.</p>
  <div class="botoes">
    <button type="submit" class="botao">Registrar</button>
    <a href="index.php">Cancelar</a>
  </div>
</form>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
