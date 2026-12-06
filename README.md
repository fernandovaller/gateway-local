# gateway-local

Simulador local do **Pagar.me Core API v5** para desenvolvimento — troque a
`base URL` e a `secret key` do seu projeto e todos os pagamentos passam a
rodar na sua máquina, inclusive os **webhooks de volta**, sem tocar no
gateway real.

![PHP](https://img.shields.io/badge/PHP-8.4%2B-777bb3) ![Symfony](https://img.shields.io/badge/Symfony-8.2-000000) ![SQLite](https://img.shields.io/badge/SQLite-3-003B57) ![License](https://img.shields.io/badge/license-MIT-green) [![CI](https://github.com/fernandovaller/gateway-local/actions/workflows/ci.yml/badge.svg)](https://github.com/fernandovaller/gateway-local/actions/workflows/ci.yml)

Ideal para: testar integrações sem cartão real nem saldo de sandbox,
reproduzir desenlaces (aprovado/recusado/antifraude) de forma
**determinística**, evoluir fluxos de webhook e debugar o que seu app
recebe — tudo offline.

> ⚠️ Ferramenta de desenvolvimento. Não use em produção: não há segurança
> real, os pagamento são fictícios e os cartões não existem.

<p align="center">
  <img src="docs/screenshots/orders.png" alt="Dashboard gateway-local — lista de pedidos" width="100%">
</p>
<p align="center">
  <img src="docs/screenshots/order-detail.png" alt="Detalhe do pedido com QR Pix e ações de simulação" width="32.5%">
  <img src="docs/screenshots/checkout.png" alt="Checkout hospedado do link de pagamento" width="32.5%">
  <img src="docs/screenshots/orders-dark.png" alt="Dashboard em tema escuro" width="32.5%">
</p>

## Por que não apenas o sandbox oficial?

| | Sandbox Pagar.me | gateway-local |
|---|---|---|
| Roda offline | ❌ | ✅ |
| Resultado determinístico | ⚠️ aleatório | ✅ por cartão/documento |
| Webhooks para `localhost` | ⚠️ tunnel | ✅ direto |
| Inspecionar/reenfileirar webhook | ❌ | ✅ dashboard |
| Pix com QR visível + auto-pay programável | ⚠️ parcial | ✅ |

## Início rápido

Requisitos: PHP 8.4+ (extensões `pdo_sqlite`, `gd`, `curl`, `intl`),
Composer, [Symfony CLI](https://symfony.com/download) (opcional).

```bash
git clone https://github.com/fernandovaller/gateway-local.git
cd gateway-local
composer install
bin/console doctrine:migrations:migrate -n      # cria var/data_dev.db
symfony serve --port 8087 --no-tls --allow-http # ou php -S 127.0.0.1:8087 -t public
```

Primeira request já configura sua chave: envie **qualquer** `sk_…` no Basic
Auth e ela é criada e passa a valer localmente.

```bash
curl -u 'sk_local_meu-projeto:' http://127.0.0.1:8087/core/v5/ping
```

Criar um pedido aprovado de cartão de crédito:

```bash
curl -u 'sk_local_meu-projeto:' -X POST http://127.0.0.1:8087/core/v5/orders \
  -H 'Content-Type: application/json' \
  -d '{
    "items": [{"code": "sku-1", "amount": 4990, "quantity": 1}],
    "customer": {"name": "Maria Silva", "email": "maria@example.com"},
    "payments": [{
      "payment_method": "credit_card",
      "credit_card": {
        "installments": 1,
        "card": {"number": "4000000000000002", "holder_name": "MARIA SILVA",
                 "exp_month": 12, "exp_year": 2030, "cvv": "123"}
      }
    }]
  }'
```

Resposta com shape fiel à v5: order `paid`, `charges[].last_transaction`
`captured`, `acquirer_return_code: 0000`, snapshot do cartão.

## Apontando seu projeto

```env
PAGARME_BASE_URL=http://127.0.0.1:8087/core/v5
PAGARME_SECRET_KEY=sk_local_meu-projeto
PAGARME_WEBHOOK_URL=http://127.0.0.1:PORTA_DO_PROJETO/webhooks/pagarme
PAGARME_WEBHOOK_SECRET=local
```

Chaves extras (uma por projeto) no dashboard → **Chaves**.

## Cartões de teste

| Número | Resultado |
|---|---|
| `4000 0000 0000 0002` | aprovado → order/charge `paid` |
| `4000 0000 0000 9995` | recusado → `failed` (código `1010`, Insufficient funds) |
| `4000 0000 0000 0010` | recusa antifraude (`antifraud_reproved`) |
| válido Luhn (outro) | aprovado |
| CVV `100` | falha antifraude (`antifraud_failed`) |

Fora de Luhn ou expirado → `400` na criação, como no gateway real. Cartões
salvos no vault (`card_id`) mantêm o desenlace pelos 4 últimos dígitos.

### Comportamento por chave (aba Chaves)

Cada `sk_local_…` pode carregar cenários: **recusar cartões** (toda cobrança
com cartão falha com `declined_by_policy` — reproduz "antifraude fora do ar"
sem mexer nos cartões de teste) e **latência artificial** em ms nas respostas
de `/core/v5` (para testar timeouts do HTTP client do seu projeto).

## Pix e Boleto (assíncronos)

Ambos entram `pending` (charge `pending_payment`) com artefatos fake porém
realistas e saem do estado por **worker/auto-pay** ou ação manual:

| Artefato | Descrição |
|---|---|
| `qr_code` | payload EMV BR Code com CRC16 real (não pagável) |
| `qr_code_url` | PNG servido por `/core/v5/pix/qr-codes/{tran}.png` (público) |
| `line` | linha digitável de 47 dígitos (bancos `001/033/237/341/745/104`) |
| `url` | página de boleto fake em `/core/v5/boleto/charges/{ch}` (público) |

`GATEWAY_AUTO_PAY_SECONDS=N`: o worker converte pendências com mais de N
segundos em `paid` (dispara `charge.paid` + `order.paid`). `0` = só manual.

### Simular o banco por CLI

```bash
bin/console gateway:charge:settle ch_xxxx --outcome=paid   # ou failed
bin/console gateway:charge:settle ch_xxxx --outcome=refund-complete
```

## Webhooks

```bash
# 1. registra o endpoint (deve responder 2xx) — ou pelo dashboard
curl -u 'sk_local_meu-projeto:' -X POST http://127.0.0.1:8087/core/v5/webhooks \
  -H 'Content-Type: application/json' \
  -d '{"url": "http://127.0.0.1:3000/webhooks/pagarme"}'

# 2. worker de entrega (loop) — entrega + auto-pay
bin/console gateway:worker          # intervalo padrão 2s
bin/console gateway:worker --once   # um tick só (cron / testes)
```

- Eventos: `order.created`, `order.paid`, `order.payment_failed`,
  `order.canceled`, `charge.created`, `charge.pending`, `charge.paid`,
  `charge.payment_failed`, `charge.updated`, `charge.canceled`,
  `charge.refunded`, `charge.processing`.
- Assinatura header `Pagar.me-Signature: t=<ts>,hmac=<hex>` — HMAC-SHA256
  sobre `"<t>.<payload>"` com `GATEWAY_WEBHOOK_SECRET`.
- Retries com backoff: 15s → 60s → 5min → 15min → 30min (máx. 5 tentativas),
  depois status `failed`. Reenvio manual pelo dashboard.
- **Cenários**: por endpoint, modo *caos* — `fail` (500 sintético que exercita
  o retry), `timeout` (sem resposta após N s) e `slow` (entrega atrasada);
  no dashboard ou `"chaos_mode": "fail", "chaos_seconds": 15` no JSON.

Verificação no projeto que recebe (copie `src/Webhooks/Signature.php` — é
zero-dependência):

```php
use App\Webhooks\Signature;

// PHP normaliza para HTTP_PAGAR_ME_SIGNATURE
$header = $_SERVER['HTTP_PAGAR_ME_SIGNATURE'] ?? '';
$valid  = Signature::verify($header, file_get_contents('php://input'), $secret);
```

## Links de pagamento e checkout hospedado

Venda web **sem escrever backend**: crie o link, abra a página de checkout
fake no navegador e simule o pagamento — o pedido é criado pelos mesmos
endpoints do projeto que recebe os webhooks.

```bash
curl -u 'sk_local_…:' -X POST http://127.0.0.1:8087/core/v5/paymentlinks \
  -H 'Content-Type: application/json' \
  -d '{
    "type": "order", "name": "Mensalidade",
    "payment_settings": {"accepted_payment_methods": ["credit_card", "pix", "boleto"]},
    "cart_settings": {"items": [{"name": "Mensalidade", "amount": 19900}]},
    "expires_in": 60, "max_paid_sessions": 5
  }'
# → id pl_…, url http://127.0.0.1:8087/payment-links/pl_… (checkout hospedado)
```

No checkout: **cartão** (regras de teste aplicadas), **Pix** (QR + botão
"já paguei") e **boleto** (digitável + documento). Os contadores
`total_sessions`/`total_paid_sessions` e `max_paid_sessions` seguem o real;
também dá para criar pela aba **Links** do dashboard.

## Tokenização (pagarme.js / TokenizeCard.js)

O fluxo client-side do gateway real funciona no simulador. `POST /core/v5/tokens?appId=pk_…`
recebe apenas a **chave pública** (sem Basic) e devolve `token_…` com snapshot do cartão;
o backend usa `credit_card.card_token` no pedido:

```bash
# 1. browser/JS tokeniza (ou use a demo: http://127.0.0.1:8087/tokenize-demo.html)
curl -X 'POST http://127.0.0.1:8087/core/v5/tokens?appId=pk_local_demo' \
  -H 'Content-Type: application/json' \
  -d '{"type":"card","card":{"number":"4000000000000002","holder_name":"MARIA SILVA","exp_month":12,"exp_year":2030,"cvv":"123"}}'

# 2. backend usa o token no pedido — mesmas regras de teste por sufixo
curl -u 'sk_local_…:' -X POST http://127.0.0.1:8087/core/v5/orders -H 'Content-Type: application/json' \
  -d '{"items":[…],"payments":[{"payment_method":"credit_card","credit_card":{"card_token":"token_…"}}]}'
```

Para páginas HTML testando como com a lib oficial, use o shim local
(`pagarme.cards.create(…)` com a mesma assinatura da lib, apontando o
gateway via options):

```html
<script src="http://127.0.0.1:8087/assets/js/pagar-me-local.js"></script>
<script>
  var pagarme = new PagarmeJs('pk_local_demo', { url: 'http://127.0.0.1:8087' });
  pagarme.cards.create({ number: '4000000000000002', holder_name: 'MARIA SILVA',
                         exp_month: 12, exp_year: 2030, cvv: '123' })
    .then(function (token) { /* token.id → card_token no seu backend */ });
</script>
```

O `appId` aceita qualquer `pk_…` (validação de formato apenas). Não há página
de cadastro de chaves públicas — informe a que quiser no client.

## Cancelamento e estorno (semântica real v5)

Igual ao gateway oficial: `DELETE /core/v5/charges/{id}` com `reason`
opcional (estorno parcial não simulado):

| Estado da cobrança | Resultado |
|---|---|
| `pending` | void: charge `canceled`, tx `canceled`, order → `canceled` |
| `authorized_pending_capture` | void (cancela a autorização) |
| `paid` (cartão) | estorno imediato: charge `canceled` + **nova** tx `refunded` (`operation_type: cancel`) |
| `paid` (pix/boleto) | estorno em 2 fases: charge `processing` + tx `pending_refund` → complete depois (botão do dashboard ou `--outcome=refund-complete`) |
| `partial_refunded` | continua recebendo estornos parciais até zerar o saldo |

**Parcial:** envie `amount` em centavos — a cobrança entra
`partial_refunded`, `canceled_amount` acumula e o order permanece `paid`
até o estorno total (então `canceled`).

**Chargeback** (ferramenta do simulador): `POST /core/v5/charges/{id}/chargeback`
em cobrança paga → `chargedback` + evento `chargeback.received` (nome que o
gateway real adota no lugar de `charge.chargedback`; a API oficial gerencia
disputas pelo dashboard deles).

Todas as cobranças canceladas/estornadas → order `canceled`.

## Dashboard

`http://127.0.0.1:8087/` — sem login (bind local):

- **Pedidos**: filtros, detalhe com QR do Pix, digitável e ações
  pagar/falhar/cancelar/estornar/capturar por cobrança;
- **Links**: criação de links de pagamento e abertura do checkout hospedado;
- **Clientes** e cartões do vault;
- **Webhooks**: CRUD de endpoints, log de entregas com reenviar;
- **Logs**: tráfego da API — payload **recebido × retornado** lado a lado,
  com duração, status e resumo da chave (a `Authorization` nunca é gravada,
  só o rótulo da chave autenticada); mantém as últimas
  `GATEWAY_TRAFFIC_LOG_LIMIT` entradas (500 por padrão), desligável com
  `GATEWAY_TRAFFIC_LOG_ENABLED=false`;
- **Inbox**: `POST /core/inbox/<qualquer-nome>` captura e valida assinaturas
  (RequestBin embutido); alternativamente `php -S 127.0.0.1:9999 bin/dev/webhook-receiver.php`;
- **Chaves**: gere uma por projeto.

## API implementada

| Método | Path |
|---|---|
| `GET` | `/core/v5/ping` (sem auth) |
| `POST`/`GET` | `/core/v5/orders` · `GET /orders/{id}` |
| `POST`/`GET` | `/core/v5/customers` · `GET`/`PUT`/`DELETE /customers/{id}` |
| `POST`/`GET` | `/core/v5/customers/{id}/cards` · `GET /cards/{id}` |
| `GET` | `/core/v5/charges` · `GET /charges/{id}` |
| `DELETE` | `/core/v5/charges/{id}` — cancela/estorna (parcial com `amount`) |
| `POST` | `/core/v5/charges/{id}/capture` · `/core/v5/charges/{id}/chargeback` (simulador) |
| `POST` | `/core/v5/tokens?appId=pk_…` — tokenização client-side |
| `POST`/`GET` | `/core/v5/paymentlinks` · `GET`/`DELETE /paymentlinks/{id}` |
| `GET` | `/payment-links/{id}` — checkout hospedado (público) · `POST .../pay · .../settle` |
| `POST`/`GET` | `/core/v5/webhooks` · `GET`/`DELETE /webhooks/{id}` |
| `GET` | `/core/v5/pix/qr-codes/{tran}.png` · `/core/v5/boleto/charges/{ch}` |
| `POST` | `/core/inbox/*` |

Listas paginam como no real: `?page=&size=` → `{data, paging:{count,limit,offset}}`.

## Configuração (`.env`)

```ini
GATEWAY_AUTO_PAY_SECONDS=0     # auto-pagamento pix/boleto (0 = off)
GATEWAY_WEBHOOK_SECRET=local   # segredo do HMAC de assinatura
GATEWAY_DEFAULT_KEY=           # vazio = self-seed com qualquer sk_…
GATEWAY_TRAFFIC_LOG_ENABLED=true # log de tráfego da API no dashboard
GATEWAY_TRAFFIC_LOG_LIMIT=500    # entradas mantidas
```

## Notas de fidelidade

- IDs, autenticação Basic, shapes de payload, paginação, status e a
  semântica de `DELETE /charges/{id}` seguem a doc oficial v5.
- `Pagar.me-Signature`: a doc pública do Pagar.me não publica o algoritmo;
  adotado o esquema Stripe-like documentado acima.
- Estorno parcial (`amount`), assinaturas/planos, split e 3DS não simulados.
- O `paid_amount` do order permanece íntegro após estorno (o acumulador é o
  `canceled_amount` da charge).
- **Tokens**: guardamos o PAN completo no `token_…` (local dev, para os cartões
  de teste funcionarem por sufixo), o consumo não valida os 60s de validade e
  `billing_address` é opcional (o real exige com token).

## Desenvolvimento

Stack: Symfony 8 + Doctrine ORM + SQLite + Twig. Estrutura:
`src/Api` (camada HTTP compatível v5, handler e simuladores),
`src/Webhooks` (dispatcher/entrega/assinatura/ciclo),
`src/Controller/Dashboard` (painel), `bin/dev` (utilitários).
O painel usa [Tabler](https://tabler.io) v1.4 (MIT) self-hosted em
`public/assets/tabler/` — funciona offline, sem CDN/build step.
Spec original do projeto em [SPEC.md](SPEC.md).

```bash
composer test        # cria/migra o db de teste e roda a suíte PHPUnit
bin/console lint:container     # valida DI
bin/console doctrine:schema:validate
```

A suíte (18 testes / 130 asserções) cobre a matriz de simulação pela
superfície HTTP real. CI via [GitHub Actions](.github/workflows/ci.yml)
executa lints + suíte a cada push/PR (badge no topo do README).

Ideias bem-vindas via issues/PRs.

## Licença

[MIT](LICENSE)
