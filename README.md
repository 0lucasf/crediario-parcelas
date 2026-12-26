# Crediário com Parcelas (carnê da loja)

Loja de móveis e eletros aqui do interior vende muito no crediário
próprio: o cliente leva a geladeira e paga em 12 parcelas no carnê.
O problema é controlar quem pagou, quem atrasou e quanto cobrar de
multa e juros sem fazer conta na mão toda vez.

Fiz esse sistema para isso: cadastra o cliente, registra a venda e o
carnê nasce pronto. Parcela vencida aparece na tela de inadimplentes
já com multa e juros calculados.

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
#    (nas linhas CREATE DATABASE e CONNECT) e crie o banco:
isql -user SYSDBA -password <senha> -input database.sql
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
recém-vendida. O script `database.sql` cria um banco novo; para
recomeçar do zero, apague o arquivo `.fdb` e rode o script de novo.
Num banco criado antes da regra da parcela mínima, a tela já recusa
financiamento que geraria parcela de R$ 0,00; para o banco recusar
também, recrie pelo script ou aplique os `CHECK`s, a exceção
`ex_financiado_minimo` e a procedure atual do `database.sql` (se já
houver parcela zerada gravada, resolva ela antes, senão o `CHECK`
novo não entra).

## Testes

Com o banco criado e o `config.php` apontando para ele:

```bash
php tests/teste_parcelas.php
```

Confere a regra da parcela mínima na tela e no banco (fronteiras
como R$ 0,03 em 3x e R$ 0,24 em 24x), que a soma das parcelas é
exatamente o valor financiado e que valor grande não estoura a
conta de centavos da procedure. Cada caso roda numa transação
desfeita no fim, então nada fica gravado.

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
