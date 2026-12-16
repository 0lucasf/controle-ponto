<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$funcionario = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM funcionarios WHERE id = ?');
    $stmt->execute([$id]);
    $funcionario = $stmt->fetch() ?: null;
    if (!$funcionario) {
        http_response_code(404);
        exit('Funcionário não encontrado.');
    }
}

$erro = '';
$valores = [
    'nome'            => $funcionario['NOME'] ?? '',
    'cargo'           => $funcionario['CARGO'] ?? '',
    'horario_entrada' => $funcionario ? horaCurta($funcionario['HORARIO_ENTRADA']) : '08:00',
    'jornada_horas'   => $funcionario ? (string) ((int) $funcionario['JORNADA_MIN'] / 60) : '8',
    'ativo'           => $funcionario ? (int) $funcionario['ATIVO'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    foreach (['nome', 'cargo', 'horario_entrada', 'jornada_horas'] as $campoNome) {
        $valores[$campoNome] = campo($_POST, $campoNome);
    }
    $valores['ativo'] = isset($_POST['ativo']) ? 1 : 0;

    $horario = DateTimeImmutable::createFromFormat('H:i', $valores['horario_entrada']);
    $jornada = lerValor($valores['jornada_horas']);

    if ($valores['nome'] === '' || tamanho($valores['nome']) > 100) {
        $erro = 'Informe o nome do funcionário (até 100 caracteres).';
    } elseif (tamanho($valores['cargo']) > 60) {
        $erro = 'O cargo pode ter no máximo 60 caracteres.';
    } elseif (!$horario || $horario->format('H:i') !== $valores['horario_entrada']) {
        $erro = 'Informe o horário de entrada, por exemplo 08:00.';
    } elseif ($jornada === null || $jornada < 1 || $jornada > 12) {
        $erro = 'A jornada diária vai de 1 a 12 horas (pode ser 7,5).';
    } elseif (!$funcionario && !conferirTokenUnico()) {
        $erro = 'Esse cadastro já foi enviado. Veja a lista de funcionários.';
    } else {
        $jornadaMin = (int) round($jornada * 60);
        transacao($pdo, function () use ($pdo, $funcionario, $valores, $jornadaMin, $id) {
            if ($funcionario) {
                $stmt = $pdo->prepare(
                    'UPDATE funcionarios SET nome = ?, cargo = ?, horario_entrada = ?, jornada_min = ?, ativo = ?
                      WHERE id = ?'
                );
                $stmt->execute([$valores['nome'], $valores['cargo'] ?: null, $valores['horario_entrada'],
                                $jornadaMin, $valores['ativo'], $id]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO funcionarios (nome, cargo, horario_entrada, jornada_min, ativo)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$valores['nome'], $valores['cargo'] ?: null, $valores['horario_entrada'],
                                $jornadaMin, $valores['ativo']]);
            }
        });
        aviso($funcionario ? 'Funcionário atualizado.' : 'Funcionário cadastrado.');
        header('Location: funcionarios.php');
        exit;
    }
}
?>
<h1><?= $funcionario ? 'Editar funcionário' : 'Novo funcionário' ?></h1>
<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <?php if (!$funcionario): ?><input type="hidden" name="token_unico" value="<?= tokenUnico() ?>"><?php endif; ?>
  <label>Nome completo
    <input type="text" name="nome" maxlength="100" required value="<?= e($valores['nome']) ?>">
  </label>
  <label>Cargo
    <input type="text" name="cargo" maxlength="60" value="<?= e($valores['cargo']) ?>" placeholder="Ex.: Caixa, estoquista, entregador">
  </label>
  <label>Horário de entrada combinado
    <input type="time" name="horario_entrada" required value="<?= e($valores['horario_entrada']) ?>">
  </label>
  <label>Jornada por dia, em horas (sem contar o almoço)
    <input type="text" name="jornada_horas" inputmode="decimal" required value="<?= e(str_replace('.', ',', $valores['jornada_horas'])) ?>">
  </label>
  <label class="marcador">
    <input type="checkbox" name="ativo" value="1" <?= $valores['ativo'] ? 'checked' : '' ?>>
    Funcionário ativo
  </label>
  <div class="botoes">
    <button type="submit" class="botao">Salvar</button>
    <a href="funcionarios.php">Cancelar</a>
  </div>
</form>

<?php require __DIR__ . '/_rodape.php'; ?>
