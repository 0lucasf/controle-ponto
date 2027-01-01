# Controle de Ponto

[![CI](https://github.com/0lucasf/controle-ponto/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/controle-ponto/actions/workflows/ci.yml)

Empresa pequena costuma controlar o ponto no caderno ou numa planilha
que ninguém atualiza. No fim do mês, fechar hora extra e falta vira
discussão. Fiz esse sistema para registrar entrada, almoço, volta e
saída de cada funcionário e já sair o relatório do mês pronto.


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Tela de hoje com a situação de cada funcionário](docs/screenshots/hoje.png)
![Relatório do mês com horas, extras, atrasos e faltas](docs/screenshots/relatorio.png)

## O que dá para fazer

- Cadastrar funcionário com cargo, horário de entrada combinado e
  jornada diária (aceita 7,5 horas, por exemplo)
- Registrar ponto na ordem do dia: entrada → almoço → volta → saída
  (dá para sair direto sem almoço, e para lançar um registro
  esquecido de outro dia — só não no futuro)
- **Tela de hoje**: quem já chegou, quem está no almoço, quem já saiu
  e quem não registrou nada
- **Relatório do mês** por funcionário: dias trabalhados, horas
  trabalhadas descontando o almoço, **horas extras**, **atrasos**
  (mais de 10 minutos depois do horário) e **faltas** em dia de semana
- Excluir registro lançado errado, para corrigir

## Tecnologias

- PHP 8 orientado a objetos, sem framework
- **Firebird 3** com PDO (`pdo_firebird`) e prepared statements
- HTML e CSS, sem JavaScript (só o confirmar de excluir registro)

Coisas do Firebird que usei de verdade:

- **Stored procedure `resumo_mes`**: os totais do mês (dias, minutos
  trabalhados, extras e atrasos) são calculados dentro do banco,
  com `DATEDIFF(MINUTE ...)` e laço `FOR SELECT` dia a dia
- **Trigger anti-duplicado**: o mesmo tipo de ponto duas vezes no
  mesmo dia é recusado pelo banco com uma `EXCEPTION` própria
- `EXTRACT(YEAR/MONTH/WEEKDAY ...)`, `DATEADD` e `FIRST 100` nas consultas

## Como rodar

Precisa de PHP 8+ com a extensão `pdo_firebird` e de um servidor
Firebird 3 (ou mais novo) rodando.

```bash
# 1. ajuste o caminho do .fdb e a senha do SYSDBA no database.sql
#    (nas linhas CREATE DATABASE e CONNECT) e crie o banco.
#    A senha vai numa variável de ambiente temporária, lida sem eco
#    (não fica no histórico do shell) e apagada logo depois:
read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
export ISC_USER=SYSDBA ISC_PASSWORD
isql -input database.sql
unset ISC_PASSWORD
#    no Linux o comando pode se chamar isql-fb

# 2. configure a conexão
cp config.example.php config.php
# edite o config.php com o caminho do .fdb e a senha do seu Firebird

# 3. suba o servidor
php -S localhost:8012 -t public
```

Acesse <http://localhost:8012> e entre com o usuário de exemplo:

- **E-mail:** `dono@exemplo.com`
- **Senha:** `ponto123`

Os funcionários e registros de exemplo são fictícios, com datas
relativas a hoje: um fez hora extra ontem, outra chegou atrasada,
outro trabalhou sem registrar almoço e uma já entrou hoje. O script
`database.sql` cria um banco **novo** — ele não serve para atualizar um
banco que já tem dados (veja "Backup e atualização" abaixo). Para
testar do zero, crie o banco de teste com outro nome de arquivo
`.fdb`, sem apagar o banco que está em uso.

## Estrutura

```
controle-ponto/
├── database.sql          # banco, trigger, procedure e exemplos
├── config.example.php
├── public/               # telas (hoje, registrar, relatório...)
│   └── assets/estilo.css
└── includes/
    ├── conexao.php       # conexão PDO com o Firebird
    └── funcoes.php       # sessão, CSRF, horas, transação...
```

## Limitações

É um projeto de estudo/portfólio. Não é um relógio de ponto
homologado: quem lança os registros é o dono/gerente, não há biometria
nem assinatura do funcionário, e falta é contada de segunda a sexta
sem considerar feriado. Também não calcula adicional noturno nem
banco de horas. Testei com Firebird 3.0 e PHP 8.3 no Linux.

## Modelagem do banco

![Diagrama entidade-relacionamento do controle de ponto: cada registro pertence a exatamente um funcionário (funcionario_id NOT NULL); a trigger trg_registros_duplicado no banco recusa o mesmo tipo de ponto duas vezes no mesmo dia; usuarios é tabela isolada, só de login.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Ordem do dia**: entrada → saída para almoço → volta → saída; sair
  direto sem almoço é permitido, lançar registro esquecido de outro dia
  também, registro no futuro não.
- **Anti-duplicado no banco** (trigger `trg_registros_duplicado`): o mesmo
  tipo duas vezes no mesmo dia é recusado com a exception
  `ex_ponto_duplicado`, mesmo gravando direto na tabela.
- **Resumo do mês** (procedure `resumo_mes`): para cada dia com entrada,
  minutos trabalhados = saída − entrada − almoço (quando os dois
  registros de almoço existem); dia sem saída não entra na soma de horas.
  Exemplo dos dados fictícios: entrada 07:58, almoço 12:00–13:00, saída
  18:30 → 572 minutos trabalhados (9h32); com jornada de 480 minutos
  (8h), são **92 minutos extras** no dia.
- **Atraso**: entrada mais de 10 minutos depois do `horario_entrada`
  combinado conta como atraso no relatório (08:25 para horário 08:00
  conta; 08:09, não).
- **Falta**: dia de semana (seg–sex) sem entrada. Feriado não é
  considerado — limitação assumida abaixo.

## Segurança e erros

- **Login com limite de tentativas:** 10 falhas em 15 minutos para o
  mesmo par conta + IP bloqueiam novas tentativas até a janela passar
  (HTTP 429 com `Retry-After`); acerto limpa o contador e o bloqueio
  não se estende sozinho. O contador fica num arquivo no diretório
  temporário do servidor — em hospedagem com vários servidores, o
  limite vale por servidor.
- **Headers de segurança** em todas as páginas: CSP (`script-src`
  só do próprio site), `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Permissions-Policy` e HSTS quando a requisição
  já é HTTPS (o cookie de sessão também ganha `Secure` em HTTPS).
- **Credencial de demonstração só em localhost:** a conta de exemplo
  do `database.sql` e a senha de banco padrão (vazia ou `masterkey`)
  são recusadas fora de localhost. Para publicar, troque a senha do
  usuário no banco e a do banco no `config.php`; para uma demonstração
  pública consciente, declare `'permitir_credencial_demo' => true`
  no `config.php`.

- Login com `password_verify` sobre hash bcrypt gravado no banco; a senha
  de exemplo do `database.sql` é pública de propósito (é dado fictício de
  estudo) e **precisa ser trocada** antes de qualquer uso real.
- Sessão com cookie `httponly` e `samesite=Lax`, regeneração do ID de
  sessão no login e token CSRF em todos os formulários que gravam dados.
- Consultas com prepared statements do PDO; saída escapada com
  `htmlspecialchars`.
- O `config.php` (caminho do `.fdb` e senha do Firebird) fica fora do Git
  pelo `.gitignore`. Em uso real, crie um usuário Firebird próprio para o
  sistema em vez de usar o `SYSDBA`, e não exponha a porta 3050 na
  internet.
- Erros de regra do banco (exceptions próprias, `CHECK`s) são tratados na
  tela com mensagem em português; erro inesperado de conexão aparece como
  falha ao conectar — confira caminho do `.fdb`, senha e se o serviço do
  Firebird está rodando.

## Backup e atualização de um banco existente

O `database.sql` é script de **criação**, não de migração: rodar de novo
num banco existente não atualiza estrutura nem deve ser o caminho para
"recomeçar". Apagar o `.fdb` apaga todos os dados de forma irreversível,
então isso nunca é o procedimento padrão.

Backup com a ferramenta oficial do Firebird (`gbak`), sem parar o banco:

```bash
read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
export ISC_USER=SYSDBA ISC_PASSWORD
gbak -b localhost:/caminho/banco.fdb backup-AAAA-MM-DD.fbk
unset ISC_PASSWORD
```

Restauração (sempre para um arquivo **novo**, conferindo antes de trocar
o banco em uso):

```bash
read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
export ISC_USER=SYSDBA ISC_PASSWORD
gbak -c backup-AAAA-MM-DD.fbk localhost:/caminho/banco-restaurado.fdb
unset ISC_PASSWORD
```

Para atualizar a estrutura de um banco que já tem dados:

1. Faça backup com `gbak` e guarde o `.fbk` fora da pasta do sistema.
2. Aplique só as alterações novas (um `ALTER TABLE`, uma procedure
   recriada com `CREATE OR ALTER`, um `CHECK` novo) num script separado,
   testando antes numa cópia restaurada do backup.
3. Se um `CHECK` novo recusar dados antigos, corrija os dados primeiro —
   não force a alteração apagando registros.
4. Só depois de conferir na cópia, aplique no banco em uso, de
   preferência com ninguém usando o sistema.

## Testes

Suíte de integração em `tests/integracao.php` (10 casos), rodada no CI
contra um **Firebird 3 real**: o workflow instala o servidor, cria o
banco de teste pelo `database.sql`, roda os testes (funcional,
login de exemplo, precisão monetária, transação/rollback e
concorrência com dois processos disputando o mesmo registro) e faz
backup com `gbak` restaurando num arquivo novo e comparando as
contagens. Também confere a sintaxe PHP (`php -l`) em PHP 8.2 e 8.3.

Reprodutibilidade do CI: runner pinado em `ubuntu-26.04` (o
`ubuntu-latest` troca de release sozinho e mudaria PHP/Firebird do
apt sem decisão), servidor Firebird 3 instalado do apt dessa release
com as versões impressas no log do run, banco descartável criado do
zero pelo `database.sql` a cada execução, fuso `America/Recife` e
espera explícita da porta do servidor antes dos testes. As datas dos
casos são relativas (`CURRENT_DATE`) ou fixas em função pura, sem
depender do dia da execução — a única fronteira é rodar exatamente
na virada da meia-noite.

Para rodar local, com um banco descartável criado pelo `database.sql`:

```bash
TEST_FB_DB=/caminho/controle_ponto_teste.fdb TEST_FB_USER=SYSDBA \
TEST_FB_PASS=... php tests/integracao.php
```

Os testes usam dados fictícios com prefixo `TESTE-` e apagam tudo no
fim. Roteiro manual rápido, com os exemplos recém-criados:

1. Entrar com o usuário de exemplo e conferir a tela de hoje.
2. Registrar a entrada de um funcionário e tentar de novo: recusado.
3. No relatório do mês, conferir hora extra e atraso dos exemplos.
4. Excluir um registro lançado errado e conferir o relatório.

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 29 casos de teste.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
