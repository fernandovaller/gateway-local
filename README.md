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
PAGARME_WEBHOOK_URL=http://127.0.0.1:PORTA_DO_PROJETO/webhooks/pagarme   # M2
```

A primeira request autenticada já semeia a chave (`GATEWAY_DEFAULT_KEY`).

## Cartões de teste (motor determinístico)

| Número | Resultado |
|---|---|
| `4000 0000 0000 0002` | aprovada → order/charge `paid` |
| `4000 0000 0000 9995` | recusada → `failed`, código `1010` (Insufficient funds) |
| `4000 0000 0000 0010` | recusa antifraude (`antifraud_reproved`) |
| válido Luhn (qualquer outro) | aprovada |
| CVV `100` | falha antifraude (`antifraud_failed`) |

Cartão fora de Luhn ou expirado → `400` na criação, como no gateway real.
Números salvos no vault (`card_id`) mantêm o desenlace da simulação dos
últimos 4 dígitos.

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

## Endpoints implementados (M1)

| Método | Path |
|---|---|
| `GET` | `/core/v5/ping` (sem auth) |
| `POST`/`GET` | `/core/v5/orders` · `GET /orders/{id}` |
| `POST`/`GET` | `/core/v5/customers` · `GET`/`PUT`/`DELETE /customers/{id}` |
| `POST`/`GET` | `/core/v5/customers/{id}/cards` · `GET /cards/{id}` |

Listas paginam como no real: `?page=&size=` → `{data, paging:{count,limit,offset}}`.
Pix/boleto retornosam `400` com aviso de planejado (M2).

## Status

- [x] **M1** — pedidos/clientes/vault + simulador de cartão
- [ ] **M2** — Pix + boleto (pending, QR, digitável) + motor de webhooks assinados
- [ ] **M3** — dashboard, cancelar/estornar, inbox de debug
