<?php

namespace Drupal\alezak_shop\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_payment\Entity\PaymentGateway;

/**
 * Single guest purchase form. Prices and cart ownership are resolved in Commerce.
 */
class QuickBuyForm extends FormBase {

  public function getFormId() {
    return 'alezak_quick_buy_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, $product_id = NULL) {
    $product_id = $product_id ?: (int) \Drupal::request()->query->get('producto', 0);
    $form['#action'] = Url::fromRoute('alezak_shop.quick_buy')->toString();
    $form['#attributes']['class'][] = 'az-guest-buy-v6';
    $form['#cache']['max-age'] = 0;
    $form['product_id'] = ['#type' => 'hidden', '#default_value' => (string) $product_id];
    if ($product_id && ($product = Product::load($product_id)) && $product->access('view')) {
      $form['product_name'] = ['#type' => 'container', '#attributes' => ['class' => ['az-buy-summary']], 'label' => ['#plain_text' => $product->label()]];
    }
    $form['notice'] = ['#markup' => '<p class="az-purchase-notice">Protege tu privacidad: utiliza datos ficticios. No solicitamos números de tarjeta ni claves bancarias.</p><button type="button" class="az-fill-demo">Rellenar ejemplo</button><div class="az-inline-error" hidden role="alert"></div>'];
    $form['first_name'] = [
      '#type' => 'textfield', '#title' => $this->t('Nombres'), '#required' => TRUE,
      '#maxlength' => 60, '#attributes' => ['placeholder'=>'Ana', 'autocomplete'=>'off'],
    ];
    $form['last_name'] = [
      '#type' => 'textfield', '#title' => $this->t('Apellidos'), '#required' => TRUE,
      '#maxlength' => 80, '#attributes' => ['placeholder'=>'Pérez', 'autocomplete'=>'off'],
    ];
    $form['email'] = [
      '#type' => 'email', '#title' => $this->t('Correo electrónico'), '#required' => TRUE,
      '#maxlength' => 100, '#attributes' => ['placeholder'=>'cliente@example.com', 'autocomplete'=>'off'],
      '#description' => $this->t('Escribe un correo con formato válido; no se verifica su existencia.'),
    ];
    $form['dni'] = [
      '#type' => 'textfield', '#title' => $this->t('DNI'), '#required' => TRUE, '#maxlength'=>8,
      '#attributes'=>['placeholder'=>'12345678','inputmode'=>'numeric','autocomplete'=>'off','pattern'=>'[0-9]{8}'],
      '#description' => $this->t('Escribe 8 dígitos. No se consulta RENIEC.'),
    ];
    $form['quantity'] = [
      '#type'=>'number', '#title'=>$this->t('Cantidad'), '#required'=>TRUE, '#min'=>1, '#max'=>10, '#step'=>1, '#default_value'=>1,
    ];
    $form['delivery'] = [
      '#type'=>'radios', '#title'=>$this->t('Modalidad de entrega'), '#required'=>TRUE, '#default_value'=>'pickup',
      '#options'=>['pickup'=>$this->t('Recojo por coordinar'),'delivery'=>$this->t('Envío por coordinar')],
    ];
    $form['payment'] = [
      '#type'=>'radios', '#title'=>$this->t('Forma de pago'), '#required'=>TRUE, '#default_value'=>'alezak_demo_yape',
      '#options'=>['alezak_demo_yape'=>$this->t('Yape'),'alezak_demo_credit'=>$this->t('Tarjeta de crédito'),'alezak_demo_debit'=>$this->t('Tarjeta de débito')],
    ];
    $form['card'] = ['#markup'=>'<div class="az-purchase-notice">El pago se confirmará después de revisar el carrito. Yape y tarjeta disponibles para registrar tu pedido sin cargo bancario.</div>'];
    $form['agree'] = ['#type'=>'checkbox', '#title'=>$this->t('Acepto agregar el producto al carrito.'), '#required'=>TRUE];
    $form['actions'] = ['#type'=>'actions', 'submit'=>['#type'=>'submit', '#value'=>$this->t('Aceptar y agregar al carrito')]];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {
    foreach (['first_name','last_name'] as $key) {
      $v = trim((string) $form_state->getValue($key));
      if (!preg_match("/^[\\p{L}][\\p{L}\\p{M} .'-]{0,79}$/uD", $v)) {
        $form_state->setErrorByName($key, $this->t('Escribe un nombre o apellido válido.'));
      }
    }
    if (!\Drupal::service('email.validator')->isValid(trim((string) $form_state->getValue('email')))) {
      $form_state->setErrorByName('email', $this->t('Escribe un correo electrónico válido.'));
    }
    if (!preg_match('/^[0-9]{8}$/D', trim((string) $form_state->getValue('dni')))) {
      $form_state->setErrorByName('dni', $this->t('El DNI debe tener 8 dígitos.'));
    }
    $product = Product::load((int) $form_state->getValue('product_id'));
    $variation = $product && $product->get('status')->value && $product->access('view') ? $product->getDefaultVariation() : NULL;
    $stores = $product ? $product->getStores() : [];
    if (!$variation || !$variation->get('status')->value || !$variation->getPrice() || !$stores) {
      $form_state->setErrorByName('product_id', $this->t('El producto no está disponible. Regresa al catálogo y elige un equipo.'));
    }
    $gateway_id = $form_state->getValue('payment');
    $gateway = in_array($gateway_id, ['alezak_demo_yape','alezak_demo_credit','alezak_demo_debit'], TRUE) ? PaymentGateway::load($gateway_id) : NULL;
    if (!$gateway || !$gateway->status()) {
      $form_state->setErrorByName('payment', $this->t('Elige un método de pago disponible.'));
    }
    if (!in_array($form_state->getValue('delivery'), ['pickup','delivery'], TRUE)) {
      $form_state->setErrorByName('delivery', $this->t('Selecciona la modalidad de entrega.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $product = Product::load((int) $form_state->getValue('product_id'));
    $variation = $product->getDefaultVariation();
    $stores = $product->getStores();
    $store = reset($stores);
    $provider = \Drupal::service('commerce_cart.cart_provider');
    $manager = \Drupal::service('commerce_cart.cart_manager');
    try {
      // ALEZAK uses the default order type. The cart provider maintains the
      // current visitor's cart session; never accept an order ID from the browser.
      $cart = $provider->getCart('default', $store);
      if (!$cart) {
        $cart = $provider->createCart('default', $store);
      }
      $manager->addEntity($cart, $variation, (string) $form_state->getValue('quantity'), TRUE);
      $cart->setEmail(strtolower(trim((string) $form_state->getValue('email'))));
      $cart->set('payment_gateway', $form_state->getValue('payment'));
      $cart->setData('alezak_demo_purchase', [
        'first_name'=>trim((string) $form_state->getValue('first_name')),
        'last_name'=>trim((string) $form_state->getValue('last_name')),
        'dni'=>trim((string) $form_state->getValue('dni')),
        'email'=>strtolower(trim((string) $form_state->getValue('email'))),
        'delivery'=>$form_state->getValue('delivery'),
        'gateway'=>$form_state->getValue('payment'),
      ]);
      $cart->save();
      $this->messenger()->addStatus($this->t('Producto agregado. Revisa tu carrito y finaliza el pedido.'));
      $form_state->setRedirect('commerce_cart.page');
    }
    catch (\Throwable $e) {
      \Drupal::logger('alezak_shop')->error('Error de compra: @class - @message', ['@class'=>get_class($e),'@message'=>$e->getMessage()]);
      $this->messenger()->addError($this->t('No se pudo confirmar la operación. Revisa tu carrito antes de volver a intentarlo.'));
      $form_state->setRedirect('commerce_cart.page');
    }
  }
}
