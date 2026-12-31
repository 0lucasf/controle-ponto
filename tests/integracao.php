<?php
/**
 * Testes funcionais e de concorrência contra um Firebird 3 real e
 * descartável, criado pelo database.sql.
 *
 * Uso:
 *   TEST_FB_DB=/caminho/controle_ponto_teste.fdb \
 *   TEST_FB_USER=SYSDBA TEST_FB_PASS=... php tests/integracao.php
 *
 * Funcionário fictício TESTE-*; apaga tudo no fim.
 */
require __DIR__ . '/../includes/funcoes.php';

function conectarTeste(): PDO
{
    $db = getenv('TEST_FB_DB') ?: '';
    if ($db === '') {
        fwrite(STDERR, "Defina TEST_FB_DB (banco Firebird descartável do database.sql).\n");
        exit(2);
    }
    $host = getenv('TEST_FB_HOST') ?: 'localhost';
    $pdo = new PDO(
        "firebird:dbname=$host:$db;charset=UTF8",
        getenv('TEST_FB_USER') ?: 'SYSDBA',
        getenv('TEST_FB_PASS') ?: ''
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

// Trabalhador: registra a ENTRADA de hoje disputando com outro processo,
// do mesmo jeito que public/registrar.php (trava no funcionário antes
// de conferir e gravar). worker <funcionario_id>
if (($argv[1] ?? '') === 'worker') {
    $pdo = conectarTeste();
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    try {
        $funcionarioId = (int) $argv[2];
        transacao($pdo, function () use ($pdo, $funcionarioId) {
            $trava = $pdo->prepare(
                'SELECT id FROM funcionarios WHERE id = ? WITH LOCK'
            );
            $trava->execute([$funcionarioId]);
            $trava->fetchColumn();
            $pdo->prepare(
                "INSERT INTO registros (funcionario_id, tipo, registrado_em)
                 VALUES (?, 'ENTRADA', CURRENT_TIMESTAMP)"
            )->execute([$funcionarioId]);
        });
        echo "OK\n";
    } catch (Throwable $e) {
        echo 'ERRO: ' . $e->getMessage() . "\n";
    }
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

// --- Leitura de valor e formatação ------------------------------------
caso('valor "1.234,56" lê 1234.56', lerValor('1.234,56') === 1234.56);
caso('valor malformado "1.2.3,45" é recusado', lerValor('1.2.3,45') === null);
caso('valor malformado "12.34,56" é recusado', lerValor('12.34,56') === null);
caso('570 minutos formata "9h30"', formatarMinutos(570) === '9h30');

$pdo = conectarTeste();
$funcionarioId = null;

try {
    caso('usuário de exemplo entra com a senha documentada', (function () use ($pdo) {
        $hash = $pdo->query(
            "SELECT senha_hash FROM usuarios WHERE email = 'dono@exemplo.com'"
        )->fetchColumn();
        return $hash && password_verify('ponto123', $hash)
            && !password_verify('errada', $hash);
    })());
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    $stmt = $pdo->prepare(
        "INSERT INTO funcionarios (nome, cargo, horario_entrada, jornada_min)
         VALUES ('TESTE-Funcionario', 'Teste', '08:00', 480) RETURNING id"
    );
    $stmt->execute();
    $funcionarioId = (int) $stmt->fetchColumn();
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    // Mês passado, dias fixos: um dia com hora extra, um com atraso.
    $mesPassado = new DateTimeImmutable('first day of last month');
    $dia = fn (int $d, string $hora): string =>
        $mesPassado->setDate((int) $mesPassado->format('Y'), (int) $mesPassado->format('m'), $d)
            ->format('Y-m-d') . ' ' . $hora;
    $registrar = function (string $tipo, string $quando) use ($pdo, $funcionarioId): void {
        $pdo->prepare(
            'INSERT INTO registros (funcionario_id, tipo, registrado_em) VALUES (?, ?, ?)'
        )->execute([$funcionarioId, $tipo, $quando]);
    };
    // Dia 10: 07:58 -> 18:30 com 1h de almoço = 572 min (92 de extra).
    $registrar('ENTRADA', $dia(10, '07:58:00'));
    $registrar('ALMOCO_SAIDA', $dia(10, '12:00:00'));
    $registrar('ALMOCO_VOLTA', $dia(10, '13:00:00'));
    $registrar('SAIDA', $dia(10, '18:30:00'));
    // Dia 11: entrada 08:25 (atraso > 10 min), 455 min trabalhados.
    $registrar('ENTRADA', $dia(11, '08:25:00'));
    $registrar('ALMOCO_SAIDA', $dia(11, '12:00:00'));
    $registrar('ALMOCO_VOLTA', $dia(11, '13:00:00'));
    $registrar('SAIDA', $dia(11, '17:00:00'));
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    caso('trigger recusa o mesmo tipo de ponto duas vezes no dia', (function () use ($registrar, $dia, $pdo) {
        try {
            $registrar('ENTRADA', $dia(10, '09:00:00'));
            return false;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return str_contains($e->getMessage(), 'EX_PONTO_DUPLICADO')
                || str_contains($e->getMessage(), 'ja foi registrado');
        }
    })());

    $stmt = $pdo->prepare('SELECT * FROM resumo_mes(?, ?, ?)');
    $stmt->execute([
        $funcionarioId,
        (int) $mesPassado->format('Y'),
        (int) $mesPassado->format('m'),
    ]);
    $resumo = $stmt->fetch();
    caso('procedure resumo_mes soma dias, minutos, extras e atrasos',
        (int) $resumo['DIAS_TRABALHADOS'] === 2
        && (int) $resumo['MINUTOS_TRABALHADOS'] === 572 + 455
        && (int) $resumo['MINUTOS_EXTRAS'] === 92
        && (int) $resumo['ATRASOS'] === 1);
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    // Rollback: transação desfeita não grava nada. (Sem autocommit,
    // senão cada statement confirma na hora e o rollBack não desfaz.)
    $antes = (int) $pdo->query(
        "SELECT COUNT(*) FROM registros WHERE funcionario_id = $funcionarioId"
    )->fetchColumn();
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    $pdo->beginTransaction();
    $registrar('ENTRADA', $dia(12, '08:00:00'));
    $pdo->rollBack();
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
    $depois = (int) $pdo->query(
        "SELECT COUNT(*) FROM registros WHERE funcionario_id = $funcionarioId"
    )->fetchColumn();
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
    caso('transação desfeita não grava o registro (rollback)',
        $antes === $depois);

    caso('CHECK do banco recusa tipo de ponto inválido', (function () use ($pdo, $funcionarioId) {
        try {
            $pdo->prepare(
                "INSERT INTO registros (funcionario_id, tipo, registrado_em)
                 VALUES (?, 'PAUSA', CURRENT_TIMESTAMP)"
            )->execute([$funcionarioId]);
            return false;
        } catch (PDOException) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return true;
        }
    })());

    // --- Concorrência: duas ENTRADAs de hoje ao mesmo tempo -----------
    $processos = [];
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open(
            [PHP_BINARY, __FILE__, 'worker', (string) $funcionarioId],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $processos[] = [$proc, $pipes];
    }
    $saidas = [];
    foreach ($processos as [$proc, $pipes]) {
        $saidas[] = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
    // Conexão nova para contar: a do teste pode estar numa transação
    // antiga, enxergando o banco de antes da disputa.
    $entradasHoje = (int) conectarTeste()->query(
        "SELECT COUNT(*) FROM registros
          WHERE funcionario_id = $funcionarioId AND tipo = 'ENTRADA'
            AND CAST(registrado_em AS DATE) = CURRENT_DATE"
    )->fetchColumn();
    if (count(array_filter($saidas, fn ($s) => $s === 'OK')) !== 1 || $entradasHoje !== 1) {
        echo '  trabalhadores: ' . implode(' | ', $saidas) . " (entradas hoje: $entradasHoje)\n";
    }
    caso('duas entradas simultâneas no mesmo dia: só uma é gravada',
        count(array_filter($saidas, fn ($s) => $s === 'OK')) === 1
        && $entradasHoje === 1);
} finally {
    if ($funcionarioId !== null) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->prepare('DELETE FROM registros WHERE funcionario_id = ?')
            ->execute([$funcionarioId]);
        $pdo->prepare('DELETE FROM funcionarios WHERE id = ?')
            ->execute([$funcionarioId]);
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    }
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
