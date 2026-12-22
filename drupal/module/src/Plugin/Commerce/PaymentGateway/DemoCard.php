<?php

namespace Drupal\alezak_shop\Plugin\Commerce\PaymentGateway;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_payment\Attribute\CommercePaymentGateway;
use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\Manual;
use Drupal\commerce_payment\PluginForm\ManualPaymentAddForm;
use Drupal\commerce_payment\PluginForm\PaymentReceiveForm;

/**
 * Gateway exclusively for a classroom demo. No card details, no bank/network.
 */
#[CommercePaymentGateway(
  id: "alezak_demo_card",
  label: new TranslatableMarkup("Registro interno ALEZAK"),
  display_label: new TranslatableMarkup("Registro interno"),
  modes: [
    "n/a" => new TranslatableMarkup("Sin cargo bancario"),
  ],
  forms: [
    "add-payment" => ManualPaymentAddForm::class,
    "receive-payment" => PaymentReceiveForm::class,
  ],
  payment_type: "payment_manual",
  requires_billing_information: FALSE,
)]
class DemoCard extends Manual {

  /**
   * The payment is captured in the demo's database only.
   */
  public function createPayment(PaymentInterface $payment, $received = FALSE) {
    parent::createPayment($payment, TRUE);
  }

  public function buildPaymentInstructions(PaymentInterface $payment) {
    $order = $payment->getOrder();
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['alezak-demo-confirmation']],
      'message' => ['#plain_text' => 'PEDIDO REGISTRADO. No se realizó ningún cargo bancario.'],
      'order' => ['#plain_text' => 'Pedido: ' . ($order->getOrderNumber() ?: $order->id())],
    ];
  }

}
