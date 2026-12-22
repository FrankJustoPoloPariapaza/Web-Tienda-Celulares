<?php
namespace Drupal\alezak_shop\Payment;

/**
 * Boundary for authorizing a payment. Production implementations must verify
 * the provider response on the server (or authenticated webhook), not a browser.
 * The demo is the only implementation enabled in this delivery.
 */
interface PaymentAuthorizerInterface {
  public function authorize(string $method, string $amount, string $currency, string $attempt, string $scenario): array;
}
