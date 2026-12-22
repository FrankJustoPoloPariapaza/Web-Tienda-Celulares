<?php
namespace Drupal\alezak_shop\Payment;

/** No remote request, wallet number, card number, PIN, OTP or real funds. */
final class DemoAuthorizer implements PaymentAuthorizerInterface {
  public const METHODS = [
    'yape' => 'Yape',
    'credit' => 'Tarjeta de crédito',
    'debit' => 'Tarjeta de débito',
  ];
  public const GATEWAYS = [
    'yape' => 'alezak_demo_yape',
    'credit' => 'alezak_demo_credit',
    'debit' => 'alezak_demo_debit',
  ];

  public function authorize(string $method, string $amount, string $currency, string $attempt, string $scenario): array {
    if (!isset(self::METHODS[$method]) || $currency !== 'PEN' || bccomp($amount, '0', 2) <= 0 || !in_array($scenario, ['approve', 'reject'], TRUE) || !preg_match('/^[a-f0-9]{32}$/D', $attempt)) {
      throw new \InvalidArgumentException('Solicitud de pago no válida.');
    }
    return [
      'approved' => $scenario === 'approve',
      'simulation' => TRUE,
      'reference' => 'SIM-' . strtoupper($attempt),
      'method' => $method,
      'amount' => $amount,
      'currency' => $currency,
    ];
  }
}
