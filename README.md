# Controle de Ponto

Empresa pequena costuma controlar o ponto no caderno ou numa planilha
que ninguém atualiza. No fim do mês, fechar hora extra e falta vira
discussão. Fiz esse sistema para registrar entrada, almoço, volta e
saída de cada funcionário e já sair o relatório do mês pronto.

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
#    (nas linhas CREATE DATABASE e CONNECT) e crie o banco:
isql -user SYSDBA -password <senha> -input database.sql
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
`database.sql` cria um banco novo; para recomeçar do zero, apague o
arquivo `.fdb` e rode o script de novo.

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
