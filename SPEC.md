# SPEC — Gateway Local (clone do Pagar.me v5)

Simulador local de pagamentos online compatível com a API **Pagar.me Core v5**
(`api.pagar.me/core/v5`), para desenvolvimento de projetos que consomem o
gateway real. O projeto em desenvolvimento troca **base URL + secret key** e
passa a operar integralmente local — incluindo recebimento de webhooks.

## 1. Stack

| Item | Escolha | Motivo |
|---|---|---|
| Framework | Symfony 8 (`skeleton` + `webapp` parcial) | stack solicitada |
| PHP | 8.4 | stack solicitada |
| Banco | SQLite (Doctrine ORM + migrations) | zero setup, arquivo único |
| Views | Twig + Stimulus leve | dashboard sem SPA |
| QR Code | `endroid/qr-code` | render dos Pix |
| HTTP | controllers tradicionais + Symfony Serializer | controle total do JSON (snake_case) — sem API Platform |

Serviço local: `symfony serve --port 8080` (bind só em localhost).

## 2. Escopo funcional

### 2.1 Camada de compatibilidade API v5
Base path `/core/v5`. Autenticação **Basic Auth** (`username: secret_key`,
senha vazia) — rejeição com `401 {message}` como no real. IDs com formato
fiel: `order_...`, `ch_...`, `cus_...`, `card_...`, `tran_...`, `at_...`.

| Endpoint | Função |
|---|---|
| `POST /core/v5/orders` | criar pedido com `items`, `customer` ou `customer_id`, `payments[]` (`credit_card` \| `pix` \| `boleto`), `metadata`, `closed`, `code`, `shipping` |
| `GET /core/v5/orders/{id}` | obter pedido (com `charges[]`) |
| `GET /core/v5/orders` | listar com paginação (`page`, `size`) |
| `POST /core/v5/customers` · `GET/PUT/DELETE /customers/{id}` | cadastro de cliente |
| `POST /core/v5/customers/{id}/cards` | vault de cartões (retorna `card_id` p/ uso em `payments.credit_card.card_id`) |
| `GET /core/v5/charges/{id}` | obter cobrança com `last_transaction` |
| `POST /core/v5/charges/{id}/cancel` · `/refund` | cancelar/estornar (dispara `charge.canceled`/`charge.refunded`) |

> Paths de cancel/estorno e estrutura de paginação serão conferidos contra a
> doc oficial durante a implementação (fix em M3 na pior hipótese).

Validações espelhadas do real: Luhn + expiração do cartão, `400` com shape
`{message, errors}` nos casos previsíveis.

### 2.2 Motor de simulação
**Cartão de crédito (síncrono)** — resultado imediato decidido por regras
nos digits finais (estilo Stripe test cards):

| Número de teste | Resultado |
|---|---|
| `4000 0000 0000 0002` | aprovada → charge `paid`, order `paid` |
| `4000 0000 0000 9995` | recusada → `failed` + `acquirer_return_code` "insufficient_funds" |
| `4000 0000 0000 0010` | recusa antifraude (`antifraud_reproved`) |
| qualquer outro válido (Luhn) | aprovada |

`CVV 100` → falha antifraude; cartão fora de Luhn/expirado → `400` na criação.

**Pix / Boleto (assíncronos)** — sempre entram `pending` com artefatos
fictícios porém realistas:
- Pix: charge `pending`, `last_transaction` com `qr_code` (payload EMV fake)
  + `qr_code_url` (PNG renderizado) + `expires_in` do request.
- Boleto: `line` (linha digitável fake), `url` (PDF fake), `due_at`.
- Mudança para `paid` (order.paid + charge.paid) por:
  1. **Auto-pay**: `GATEWAY_AUTO_PAY_SECONDS=N` (0 = desligado) no `.env` —
     worker converte pendências expiradas; e/ou
  2. **Ação manual** no dashboard ("pago" / "falhar" em um clique).

### 2.3 Motor de webhooks
- Endpoints registrados no dashboard (`webhook_endpoints`), por API key.
- Payload fiel de envelope: `{id, type, created_at, data}` com os eventos
  `order.created`, `order.paid`, `order.payment_failed`, `order.canceled`,
  `charge.created`, `charge.paid`, `charge.payment_failed`, `charge.pending`,
  `charge.updated`, `charge.refunded`, `charge.canceled`
  (`charge.antifraud_*` nos cenários de fraud).
- Header de assinatura: `Pagar.me-Signature: t=<ts>,v1=<hmac-sha256(body+ts)>`
  com `GATEWAY_WEBHOOK_SECRET` compartilhado.
- Entrega via worker (`bin/console gateway:webhooks:worker`), retry com
  backoff (5s → 60s → 5min → desiste), registro integral em
  `webhook_deliveries` (tentativas, `response_status`, payload).
- **Inbox**: rota `POST /core/inbox/{token}` embutida que captura qualquer
  webhook para depuração (funciona como RequestBin do dashboard).

### 2.4 Dashboard (Twig)
- **Orders/Charges**: filtros por status/método; ações manuais pagar/falhar/
  cancelar/estornar; visualização do QR Pix.
- **Clientes & cartões** guardados.
- **Chaves de API**: CRUD de `sk_local_...`.
- **Webhooks**: CRUD de endpoints, log de entregas com "reenviar", inbox de
  debug.
- Sem login (ferramenta de dev local) — protegida só por bind em localhost.

## 3. Modelo de dados

`api_keys`, `customers`, `cards` (vault), `orders` + `order_items`,
`charges` + `transactions` (uma linha por tentativa; `last_transaction` =
mais recente), `webhook_endpoints`, `webhook_deliveries`, `inbox_messages`.
Tudo JSON1/Doctrine `json` para `metadata`, payloads e snapshots de resposta.

## 4. Roadmap

| Marco | Conteúdo | Critério de aceite |
|---|---|---|
| **M1** | Esqueleto Symfony; migrations; auth Basic; Orders + Customers; cartão sync com regras de teste | criar pedido com cartão fake e receber `paid`/`failed` fiel ao exemplo da doc |
| **M2** | Pix + boleto (pending + QR/digitável); motor de webhooks com assinatura + retry + worker | projeto local recebe `charge.paid` assinado; Pix muda p/ pago por auto-pay e por clique |
| **M3** | Dashboard completo; cancel/estorno; listing paginado; inbox de debug; revisão de paths vs doc oficial | fluxo ponta-a-ponta no dashboard sem SQL manual |

**Fora de escopo (por decisão):** assinaturas/planos, split/repasset
(`recipient_id`), antifraude real, wallets, vouchers/debit, Google Pay,
multi-locale, alta escalabilidade. Entregues além do escopo original:
tokenização pagarme.js (`/core/v5/tokens` + shim local), logs de tráfego
com inspeção request×response, pré-autorização/captura (`auth_only` +
`POST /charges/{id}/capture`) e links de pagamento com checkout hospedado
(`/core/v5/paymentlinks` + `/payment-links/{id}`), suíte PHPUnit e CI.

## 6. Notas de fidelidade descobertas contra a doc oficial

- Cancelamento/estorno real: `DELETE /core/v5/charges/{id}` (não `POST /cancel`)
  — cartão pago: charge `canceled` + nova transaction `refunded`
  (`operation_type: cancel`); pix/boleto: charge `processing` + tx
  `pending_refund`, concluído depois (estorno assíncrono real).
- Vocabulário v5: `refunded` = estornada, `voided` = cancelada.
- `Request::get()` removido no Symfony 7+ — dashboard usa `app.current_route`.
- Doc pública do Pagar.me não expõe o algoritmo de assinatura de webhook;
  adotado esquema Stripe-like (`t=<ts>,hmac=<hex>` HMAC-SHA256 sobre
  `t.payload`), classe `App\Webhooks\Signature` copiável para os projetos.
- Tokenização client-side (pagarme.js): `POST /core/v5/tokens?appId=pk_…` sem
  Basic (auth só pela pk no query param). Desvios locais: PAN completo é
  armazenado no token (permite regras de teste por sufixo), validade de 60s
  não é imposta no consumo, `billing_address` opcional. Shim local
  `public/assets/js/pagar-me-local.js` replica a API de `PagarmeJs#cards.create`.

## 5. Configuração (`.env`)

```ini
GATEWAY_AUTO_PAY_SECONDS=0        # auto-pagamento de pix/boleto
GATEWAY_WEBHOOK_SECRET=local      # segredo p/ Pagar.me-Signature
GATEWAY_DEFAULT_KEY=sk_local_seed # chave seed criada no primeiro boot
```
