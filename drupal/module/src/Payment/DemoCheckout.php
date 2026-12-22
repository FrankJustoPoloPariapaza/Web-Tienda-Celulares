<?php
namespace Drupal\alezak_shop\Payment;

use Drupal\alezak_shop\Receipt\ReceiptData;
use Drupal\commerce_order\Entity\OrderInterface;

/**
 * Settles only local demo payments. Never handles payment card or wallet data.
 * Lock + database transaction prevent duplicate payments/receipts on re-submit.
 */
final class DemoCheckout {
  public static function cart(): ?OrderInterface {
    $carts = array_values(array_filter(\Drupal::service('commerce_cart.cart_provider')->getCarts(), static fn($c) => $c->getState()->getId() === 'draft' && count($c->getItems()) > 0));
    return count($carts) === 1 ? $carts[0] : NULL;
  }

  public static function settle(string $orderId, string $fingerprint, array $buyer, string $method, string $scenario): array {
    $lock = \Drupal::service('lock');
    $key = 'alezak.demo.checkout.' . $orderId;
    if (!$lock->acquire($key, 30.0)) throw new \RuntimeException('Hay un pago en proceso. Espera unos segundos y revisa tu carrito.');
    $tx = NULL;
    try {
      $cart = self::cart();
      if (!$cart || (string)$cart->id() !== $orderId) throw new \DomainException('El carrito ya no está disponible. Revisa tu pedido.');
      $storage = \Drupal::entityTypeManager()->getStorage('commerce_order');
      $storage->resetCache([$orderId]);
      $order = $storage->load($orderId);
      if (!$order || $order->getState()->getId() !== 'draft' || $order->getData(ReceiptData::KEY)) throw new \DomainException('Este pedido ya se procesó o no está disponible.');
      if (!hash_equals(ReceiptData::fingerprint($order), $fingerprint)) throw new \DomainException('El carrito cambió. Revisa los importes y vuelve a confirmar.');
      $snapshot = ReceiptData::snapshot($order);
      $paymentStorage = \Drupal::entityTypeManager()->getStorage('commerce_payment');
      if ($paymentStorage->loadByProperties(['order_id'=>$orderId])) throw new \DomainException('Este pedido ya tiene un registro de pago. Consulta con administración.');
      $gatewayId = DemoAuthorizer::GATEWAYS[$method] ?? '';
      $gateway = \Drupal\commerce_payment\Entity\PaymentGateway::load($gatewayId);
      if (!$gateway || !$gateway->status() || $gateway->getPlugin()->getPluginId() !== 'alezak_demo_card') throw new \DomainException('La forma de pago no está habilitada.');
      $result = (new DemoAuthorizer())->authorize($method, $snapshot['total'], 'PEN', bin2hex(random_bytes(16)), $scenario);
      if (!$result['approved']) return ['approved'=>FALSE];

      $tx = \Drupal::database()->startTransaction();
      $order->setEmail($buyer['email']);
      $order->set('payment_gateway', $gatewayId);
      $order->setData('alezak_demo_purchase', $buyer + ['gateway'=>$gatewayId]);
      $order->save();
      $payment = $paymentStorage->create([
        'type'=>'payment_manual', 'state'=>'new', 'amount'=>$order->getTotalPrice(), 'payment_gateway'=>$gatewayId,
        'order_id'=>$orderId, 'remote_id'=>$result['reference'],
      ]);
      $gateway->getPlugin()->createPayment($payment, TRUE);
      if ($payment->getState()->getId() !== 'completed') throw new \RuntimeException('No se pudo registrar la operación.');

      // The payment save may update the order total_paid field via Commerce.
      $storage->resetCache([$orderId]);
      $order = $storage->load($orderId);
      \Drupal::service('commerce_payment.order_updater')->updateOrder($order, TRUE);
      $storage->resetCache([$orderId]);
      $order = $storage->load($orderId);
      if (bccomp(ReceiptData::money($order->getTotalPaid()), $snapshot['total'], 2) !== 0) throw new \RuntimeException('El pago no cubre el importe del pedido.');
      if ($order->getState()->getId() === 'draft') {
        $order->getState()->applyTransitionById('place');
        // Commerce's place subscriber assigns the order number and finalizes the cart.
        $order->save();
      }
      if (in_array($order->getState()->getId(), ['draft','canceled'], TRUE)) throw new \RuntimeException('No se pudo registrar el pedido.');
      $receipt = ReceiptData::create($order, $snapshot, $buyer, $result, (string)$payment->id());
      $order->setData(ReceiptData::KEY, $receipt);
      $order->save();
      // Commit before the receipt link is issued.
      unset($tx);
      return ['approved'=>TRUE, 'order_id'=>$orderId];
    }
    catch (\Throwable $e) {
      if (isset($tx)) $tx->rollBack();
      throw $e;
    }
    finally {
      $lock->release($key);
    }
  }
}
