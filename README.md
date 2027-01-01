# Crediário com Parcelas (carnê da loja)

[![CI](https://github.com/0lucasf/crediario-parcelas/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/crediario-parcelas/actions/workflows/ci.yml)

Loja de móveis e eletros aqui do interior vende muito no crediário
próprio: o cliente leva a geladeira e paga em 12 parcelas no carnê.
O problema é controlar quem pagou, quem atrasou e quanto cobrar de
multa e juros sem fazer conta na mão toda vez.

Fiz esse sistema para isso: cadastra o cliente, registra a venda e o
carnê nasce pronto. Parcela vencida aparece na tela de inadimplentes
já com multa e juros calculados.


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Painel do crediário com vencidos e próximos vencimentos](docs/screenshots/painel.png)
![Tela de inadimplentes com multa e juros calculados](docs/screenshots/inadimplentes.png)

## O que dá para fazer

- Cadastrar cliente com telefone e endereço
- Registrar venda com entrada (ou sem) e de 1 a 24 parcelas
- **Carnê gerado automaticamente**, com os centavos da divisão indo
  para a última parcela (1000 em 3x vira 333,33 + 333,33 + 333,34).
  Cada parcela vale pelo menos R$ 0,01: financiar R$ 0,01 em 3x é
  recusado com explicação, em vez de gerar parcelas de R$ 0,00
- Receber parcela mostrando a conta: valor, **multa de 2%** e **juros
  de 1% ao mês** proporcionais aos dias de atraso
- Parcela paga não baixa duas vezes, nem com duas pessoas recebendo
  ao mesmo tempo
- Painel com total vencido, a receber no mês e total em aberto
- Tela de inadimplentes com telefone, para cobrar
- Carnê imprimível (botão de imprimir esconde o menu)

## Tecnologias

- PHP 8 orientado a objetos, sem framework
- **Firebird 3** com PDO (`pdo_firebird`) e prepared statements
- HTML e CSS, sem JavaScript

Coisas do Firebird que usei de verdade:

- **Stored procedure `gerar_parcelas`**: quem monta o carnê é o banco,
  dividindo em centavos para não perder dinheiro no arredondamento e
  usando `DATEADD(MONTH, ...)` para os vencimentos
- **Função SQL `encargo_atraso`**: multa + juros calculados dentro do
  banco, para a tela de baixa e a de inadimplentes nunca discordarem
- **View `vw_parcelas`** com dias de atraso, `IDENTITY` para os IDs e
  `WITH LOCK` na baixa da parcela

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
php -S localhost:8011 -t public
```

Acesse <http://localhost:8011> e entre com o usuário de exemplo:

- **E-mail:** `dono@exemplo.com`
- **Senha:** `crediario123`

Os clientes e vendas de exemplo são fictícios, com datas relativas a
hoje: uma geladeira com parcela vencida, um sofá em dia e uma TV
recém-vendida. O script `database.sql` cria um banco **novo** — ele não serve para
atualizar um banco que já tem dados (veja "Backup e atualização"
abaixo). Para testar do zero, crie o banco de teste com outro nome de
arquivo `.fdb`, sem apagar o banco que está em uso.
Num banco criado antes da regra da parcela mínima, a tela já recusa
financiamento que geraria parcela de R$ 0,00; para o banco recusar
também, recrie pelo script ou aplique os `CHECK`s, a exceção
`ex_financiado_minimo` e a procedure atual do `database.sql` (se já
houver parcela zerada gravada, resolva ela antes, senão o `CHECK`
novo não entra).

## Testes

Duas suítes, as duas rodando no CI contra um **Firebird 3 real** (o
workflow instala o servidor, cria o banco de teste pelo
`database.sql`, roda os testes e faz backup com `gbak` restaurando
num arquivo novo e comparando as contagens; a sintaxe PHP é conferida
em PHP 8.2 e 8.3):

Reprodutibilidade do CI: runner pinado em `ubuntu-26.04` (o
`ubuntu-latest` troca de release sozinho e mudaria PHP/Firebird do
apt sem decisão), servidor Firebird 3 instalado do apt dessa release
com as versões impressas no log do run, banco descartável criado do
zero pelo `database.sql` a cada execução, fuso `America/Recife` e
espera explícita da porta do servidor antes dos testes. As datas dos
casos são relativas (`CURRENT_DATE`) ou fixas em função pura, sem
depender do dia da execução — a única fronteira é rodar exatamente
na virada da meia-noite.

- `tests/teste_parcelas.php` — **23 conferências** da regra da parcela
  mínima na tela e no banco (fronteiras como R$ 0,03 em 3x passa e
  R$ 0,02 não; R$ 0,24 em 24x passa e R$ 0,23 não), da soma das
  parcelas igual ao valor financiado e de valor grande sem estourar a
  conta de centavos da procedure (`BIGINT`). Cada caso roda numa
  transação desfeita no fim.
- `tests/integracao.php` — **13 casos** funcionais: login de exemplo,
  encargo de atraso exato (multa + juros), carnê e view de atraso,
  rollback de venda + parcelas, CHECK de entrada e duas baixas
  simultâneas da mesma parcela (só uma recebe).

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 55 casos de teste.

Para rodar local, crie um `.fdb` descartável pelo `database.sql`
(outro nome de arquivo, nunca o banco em uso), aponte o `config.php`
para ele e rode:

```bash
php tests/teste_parcelas.php
TEST_FB_DB=/caminho/crediario_teste.fdb TEST_FB_USER=SYSDBA \
TEST_FB_PASS=... php tests/integracao.php
```

Roteiro manual rápido: entrar com o usuário de exemplo, conferir no
painel a parcela vencida da geladeira, abrir Inadimplentes e ver multa +
juros, receber uma parcela e confirmar que ela some dos vencidos e não
aceita segunda baixa.

## Estrutura

```
crediario-parcelas/
├── database.sql          # banco, procedure, função, view e exemplos
├── config.example.php
├── public/               # telas (painel, vendas, carnê, baixa...)
│   └── assets/estilo.css
├── tests/
│   └── teste_parcelas.php  # regressão da parcela mínima e da soma
└── app/
    ├── conexao.php       # conexão PDO com o Firebird
    └── funcoes.php       # sessão, CSRF, dinheiro, transação...
```

## Limitações

É um projeto de estudo/portfólio, feito para eu praticar PHP com
Firebird num problema real de loja. Ainda não tem: pagamento parcial
de parcela, renegociação de dívida, aviso automático por WhatsApp nem
consulta de crédito do cliente. A multa e os juros são fixos (2% e
1% ao mês). Testei com Firebird 3.0 e PHP 8.3 no Linux.

## Modelagem do banco

![Diagrama entidade-relacionamento do crediário: cada venda pertence a exatamente um cliente e cada parcela a exatamente uma venda; no banco uma venda pode ter zero ou muitas parcelas, e é a procedure gerar_parcelas, chamada pela aplicação na mesma transação, que gera de 1 a 24 parcelas; usuarios é tabela isolada, só de login.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Divisão do carnê** (procedure `gerar_parcelas`): o financiado
  (`valor_total - entrada`) é dividido em centavos inteiros; a sobra vai
  para a última parcela. Exemplo: R$ 1.000,00 em 3x vira
  R$ 333,33 + R$ 333,33 + R$ 333,34 — a soma é exatamente R$ 1.000,00.
- **Parcela mínima de R$ 0,01**: se o financiado tiver menos centavos que
  parcelas (ex.: R$ 0,01 em 3x), a venda é recusada na tela, pelo `CHECK`
  `ck_vendas_financiado_minimo`, pela exception `ex_financiado_minimo` da
  procedure e pelo `CHECK` de valor positivo em `parcelas`. Nada é
  arredondado em silêncio nem a quantidade de parcelas é mudada sozinha.
- **Atraso** (função `encargo_atraso`): multa de 2% uma vez + juros de
  1% ao mês proporcionais aos dias. Exemplo: parcela de R$ 250,00 com
  30 dias de atraso paga R$ 250,00 + R$ 5,00 (multa) + R$ 2,50 (juros) =
  **R$ 257,50**. Com 15 dias, os juros caem pela metade: R$ 1,25.
- **Baixa sem duplicar**: a parcela é travada com `WITH LOCK` na
  transação de recebimento; parcela já paga não baixa de novo.
- A view `vw_parcelas` junta parcela, venda e cliente e calcula
  `dias_atraso`; painel e inadimplentes leem dela, então os números não
  divergem entre telas.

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

Migração específica já documentada neste projeto: banco criado antes da
regra da parcela mínima continua recusando a venda na tela; para o banco
recusar também, aplique os `CHECK`s, a exception e a procedure atual do
`database.sql` seguindo os passos acima (resolvendo antes qualquer
parcela zerada já gravada).

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
