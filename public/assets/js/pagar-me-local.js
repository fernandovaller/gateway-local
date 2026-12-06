/* gateway-local — drop-in shim compatível com a API pública do pagarme.js v5
 * (TokenizeCard.js) para desenvolvimento offline.
 *
 * Uso na sua página (igual à lib oficial, com base URL local):
 *
 *   <script src="http://127.0.0.1:8087/assets/js/pagar-me-local.js"></script>
 *   <script>
 *     var pagarme = new PagarmeJs('pk_local_demo', { url: 'http://127.0.0.1:8087' });
 *     pagarme.cards.create({
 *       number: '4000000000000002',
 *       holder_name: 'MARIA SILVA',
 *       exp_month: 12, exp_year: 2030,
 *       cvv: '123'
 *     }).then(function (token) {
 *       // token.id (token_...), token.card.last_four_digits, ... — mande
 *       // credit_card.card_token para o POST /orders do seu backend.
 *     }).catch(function (err) { /* err.message ... */ /* });
 *   </script>
 */
(function (global) {
  'use strict';

  function PagarmeJs(publicKey, options) {
    options = options || {};
    if (!publicKey || String(publicKey).slice(0, 3) !== 'pk_') {
      throw new Error('PagarmeJs requires the merchant public key (pk_...) as first argument');
    }
    this.publicKey = String(publicKey);
    this.url = String(options.url || 'https://api.pagar.me').replace(/\/+$/, '');
  }

  PagarmeJs.prototype.cards = null;

  function httpError(status, body) {
    var err = new Error((body && body.message) || 'request failed with HTTP ' + status);
    err.status = status;
    err.body = body;
    return err;
  }

  function createCard(fields) {
    if (this.publicKey === undefined) throw new Error('instance is not initialized');
    if (!fields || typeof fields !== 'object') {
      return Promise.reject(new Error('cards.create requires a card object'));
    }
    return fetch(this.url + '/core/v5/tokens?appId=' + encodeURIComponent(this.publicKey), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: 'card', card: fields })
    }).then(function (resp) {
      return resp.json().catch(function () { return null; }).then(function (body) {
        if (!resp.ok) throw httpError(resp.status, body);
        return body;
      });
    });
  }

  Object.defineProperty(PagarmeJs.prototype, 'cards', {
    get: function () {
      var self = this;
      return { create: createCard.bind(self) };
    }
  });

  global.PagarmeJs = PagarmeJs;
})(typeof window !== 'undefined' ? window : this);
