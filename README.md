# gateway-local

Simulador local do **Pagar.me Core v5** para desenvolvimento de projetos que
consomem o gateway real. Troque base URL + secret key no projeto e todos os
pagamentos passam a rodar aqui — incluindo webhooks de volta (M2).

Spec completa: [`SPEC.md`](SPEC.md).

## Rodar

```bash
composer install
bin/console doctrine:migrations:migrate -n   # sqlite var/data_dev.db
symfony serve --port 8087 --no-tls --allow-http
```

Base URL local: `http://127.0.0.1:8087/core/v5`
Auth Basic: `username=GATEWAY_DEFAULT_KEY, password=` (seed do `.env`:
`sk_local_1q2w3e4r5t6y7u8i9o0p`).

## Apontando um projeto

```env
PAGARME_BASE_URL=http://127.0.0.1:8087/core/v5
PAGARME_SECRET_KEY=sk_local_1q2w3e4r5t6y7u8i9o0p
PAGARME_WEBHOOK_URL=http://127.0.0.1:PORTA_DO_PROJETO/webhooks/pagarme
PAGARME_WEBHOOK_SECRET=local
```

A primeira request autenticada já semeia a chave (`GATEWAY_DEFAULT_KEY`).

## Webhooks (motor de entrega)

```bash
# 1. registra um endpoint (deve responder 2xx)
curl -u 'sk_local_...:' -X POST http://127.0.0.1:8087/core/v5/webhooks \
  -H 'Content-Type: application/json' \
  -d '{"url": "http://127.0.0.1:PORTA_DO_PROJETO/webhooks/pagarme"}'

# 2. roda o worker de entrega (loop) — entrega + auto-pay
bin/console gateway:worker                 # intervalo 2s
bin/console gateway:worker --once          # um tick só (cron/testes)
GATEWAY_AUTO_PAY_SECONDS=5 bin/console gateway:worker

# 3. simula o banco confirmando/recusando um pix/boleto pendente
bin/console gateway:charge:settle ch_xxxx --outcome=paid    # ou --outcome=failed
```

Entrega assinada com `Pagar.me-Signature: t=<ts>,hmac=<hex>`
(HMAC-SHA256 sobre `"<t>.<payload>"`, segredo `GATEWAY_WEBHOOK_SECRET`).
Retries com backoff de 15s → 60s → 5min → 15min → 30min (máx. 5 tentativas),
então status `failed`. Verificação no projeto que recebe:

```php
use App\Webhooks\Signature; // copie a classe; é zero-dependência

$header = $_SERVER['HTTP_PAGAR_ME_SIGNATURE'] ?? ''; // Pagar.me-Signature
$valid  = Signature::verify($header, file_get_contents('php://input'), $secret);
```

Para depurar: `php -S 127.0.0.1:9999 bin/dev/webhook-receiver.php` grava o
inbox em `var/webhooks-inbox.log` (valida a assinatura também).

## Cartões de teste (motor determinístico)| Número | Resultado |
|---|---|
| `4000 0000 0000 0002` | aprovada → order/charge `paid` |
| `4000 0000 0000 9995` | recusada → `failed`, código `1010` (Insufficient funds) |
| `4000 0000 0000 0010` | recusa antifraude (`antifraud_reproved`) |
| válido Luhn (qualquer outro) | aprovada |
| CVV `100` | falha antifraude (`antifraud_failed`) |

Cartão fora de Luhn ou expirado → `400` na criação, como no gateway real.
Números salvos no vault (`card_id`) mantêm o desenlace da simulação dos
últimos 4 dígitos.

## Pix e Boleto (assíncronos)

Ambos entram `pending` (charge `pending_payment`) com artefatos fake porém
realistas e saem do estado apenas por **worker/auto-pay** ou
**gateway:charge:settle**:

| Artefato | Descrição |
|---|---|
| `qr_code` | payload EMV BR Code (CRC16 real, não pagável) |
| `qr_code_url` | PNG servido pela rota pública `/core/v5/pix/qr-codes/{tran}.png` |
| `line` | linha digitável 47 dígitos (banco `001/033/237/341/745/104`) |
| `url` | página de boleto fake servida por `/core/v5/boleto/charges/{ch}` |

`GATEWAY_AUTO_PAY_SECONDS=N`: worker converte pendências com mais de N
segundos em `paid` e dispara `charge.paid` + `order.paid`. Com `0` (default)
só settle manual no worker/dashboard.

## Cancelamento e estorno (semântica real v5)

Como no gateway oficial, é `DELETE /core/v5/charges/{id}` com `reason`
opcional (parcial não simulado):

| Estado da cobrança | Resultado |
|---|---|
| `pending` | cancela (void): charge `canceled`, tx `canceled`, order → `canceled` + `charge.canceled`/`order.canceled` |
| `paid` (cartão) | estorno imediato: charge `canceled`, **nova** tx `refunded` (`operation_type: cancel`) + `charge.refunded` |
| `paid` (pix/boleto) | estorno em duas fases: charge `processing`, tx `pending_refund` + `charge.processing`; conclua pelo botão do dashboard ou `gateway:charge:settle ch_x --outcome=refund-complete` |

Quando todas as cobranças estiverem canceladas/estornadas, o order vai para
`canceled` (emite `order.canceled`).

## Dashboard local

`http://127.0.0.1:8087/` — sem login (ferramenta de dev):

- **Pedidos**: filtro por status; detalhe com QR do Pix, linha digitável e
  botões pagar/falhar/cancelar/estornar por cobrança;
- **Clientes/Cartões** do vault;
- **Webhooks**: CRUD de endpoints, log de entregas com reenviar;
- **Inbox**: `POST /core/inbox/<nome>` captura e valida assinaturas —
  alternativa sem subir nada extra (`bin/dev/webhook-receiver.php` continua
  disponível para um servidor isolado);
- **Chaves**: criação de `sk_local_…` por projeto que estiver testando.

## Exemplo

```bash
curl -u 'sk_local_1q2w3e4r5t6y7u8i9o0p:' -X POST \
  http://127.0.0.1:8087/core/v5/orders \
  -H 'Content-Type: application/json' \
  -d '{
    "closed": true,
    "code": "ped-001",
    "items": [{"code": "sku-1", "amount": 4990, "quantity": 1}],
    "customer": {"name": "Fernando Valler", "email": "fernando@example.com"},
    "payments": [{
      "payment_method": "credit_card",
      "credit_card": {
        "installments": 1,
        "card": {"number": "4000000000000002", "holder_name": "FERNANDO VALLER",
                 "exp_month": 12, "exp_year": 2030, "cvv": "123"}
      }
    }]
  }'
```

Resposta: order `paid` com `charges[].last_transaction` (`captured`,
`acquirer_return_code: 0000`, snapshot do cartão).

## Endpoints implementados

| Método | Path |
|---|---|
| `GET` | `/core/v5/ping` (sem auth) |
| `POST`/`GET` | `/core/v5/orders` · `GET /orders/{id}` |
| `POST`/`GET` | `/core/v5/customers` · `GET`/`PUT`/`DELETE /customers/{id}` |
| `POST`/`GET` | `/core/v5/customers/{id}/cards` · `GET /cards/{id}` |
| `POST`/`GET` | `/core/v5/webhooks` · `GET`/`DELETE /webhooks/{id}` |
| `GET` | `/core/v5/charges` · `GET /charges/{id}` |
| `DELETE` | `/core/v5/charges/{id}` — cancela pendente ou estorna pago |
| `GET` | `/core/v5/pix/qr-codes/{tran}.png` (sem auth) |
| `GET` | `/core/v5/boleto/charges/{ch}` (sem auth) |
| `POST` | `/core/inbox/*` — inbox de debug (sem auth) |
| `*` | `/dashboard/*` — painel (orders, customers, keys, webhooks, inbox) |

Listas paginam como no real: `?page=&size=` → `{data, paging:{count,limit,offset}}`.
Eventos emitidos: `order.created`, `order.paid`, `order.payment_failed`,
`charge.created`, `charge.pending`, `charge.paid`, `charge.payment_failed`,
`charge.updated` (assinaturas/recorrência e splitters ainda não).

## Status

- [x] **M1** — pedidos/clientes/vault + simulador de cartão
- [x] **M2** — Pix + boleto (pending, QR, digitável) + webhooks assinados com retry
- [x] **M3** — dashboard, cancelar/estornar (DELETE /charges), inbox embutido, paths conferidos com a doc oficial

Observações de fidelidade: estorno parcial (`amount`) ainda não simulado;
order `paid` original permanece com `paid_amount` íntegro ao estornar (o
`canceled_amount` da charge é o acumulador); `Pagar.me-Signature` segue o
esquema Stripe-like — a doc pública do Pagar.me não publica o algoritmo.
