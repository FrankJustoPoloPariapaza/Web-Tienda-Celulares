<?php
namespace Drupal\alezak_shop\Payment;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/** Keep existing Commerce cart/checkout links working with the new UI. */
final class CheckoutRouteSubscriber extends RouteSubscriberBase {
  protected function alterRoutes(RouteCollection $collection) {
    if ($route=$collection->get('commerce_checkout.form')) {
      $route->setDefault('_controller','\\Drupal\\alezak_shop\\Controller\\ReceiptController::legacyCheckout');
      // Preserve Commerce's original cart ownership checks.
    }
  }
}
