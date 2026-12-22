# ALEZAK Celulares — compra, pagos y recibos

## Actualizar una instalación existente

Usa el paquete de actualización ALEZAK_Pagos_Recibos.zip. No ejecutes setup.sh en un servidor con datos.
Desde Windows PowerShell, en Descargas:

```powershell
cd "$env:USERPROFILE\Downloads"
scp -i .\alezak-key.pem .\ALEZAK_Pagos_Recibos.zip ubuntu@52.87.2.224:~/
ssh -i .\alezak-key.pem ubuntu@52.87.2.224
```

Comprueba que la IP elástica sigue siendo la indicada. Dentro de Ubuntu:

```bash
cd ~
unzip -o ALEZAK_Pagos_Recibos.zip
bash alezak-pagos/apply.sh
```

La actualización requiere la instalación anterior de ALEZAK en ~/alezak-celulares, contenedores en ejecución y pagos simulados anteriores. Hace copia privada de la base de datos y de archivos reemplazados, comprueba sintaxis PHP en el servidor, registra rutas y el método simulado Yape, traduce etiquetas, prueba el flujo con una compra aislada y restaura los archivos anteriores ante un fallo. La configuración puede cambiar; la BD no se restaura automáticamente para no borrar ventas. No borra productos ni pedidos existentes. El flujo publicado de n8n se conserva; la tienda adapta respuestas antiguas de ayuda sobre el pago.

Después, recarga la web con Ctrl+F5. Si el instalador muestra un error, conserva el texto y el respaldo privado. No borres contenedores ni volúmenes. No ejecutes la instalación desde cero.

## Compra

1. Selecciona un celular, pulsa Comprar ahora, completa datos ficticios y añade al carrito.
2. Revisa cantidades y actualiza el carrito si las cambias. Pulsa Continuar al pago.
3. En la pantalla de pago, revisa o completa los nombres, apellidos, correo, DNI de 8 dígitos, RUC opcional de 11 dígitos, modalidad de entrega y dirección cuando corresponda. Elige Yape, tarjeta de crédito o débito.
4. Para simular un rechazo elige Pago rechazado, acepta y confirma. Debe permanecer el pedido pendiente, sin recibo ni pago completado.
5. Para finalizar el pedido selecciona Pago aprobado. Acepta y confirma. Se registra el pedido y el pago de simulación en Commerce, y se genera un recibo interno.
6. Descarga el PDF. Incluye número correlativo basado en ID de pedido (puede haber saltos), fecha y hora Perú, emisor/RUC, cliente y documentos, productos, precios unitarios, cantidades, subtotales, ajustes, total y método/referencia simulados. Los datos se guardan como una copia fija del pago. Los invitados solo pueden volver a abrir los recibos de su sesión; el administrador tiene acceso autorizado.

No se recopilan números de tarjeta, CVV, claves ni códigos Yape; no hay transacciones bancarias. Usa solo identidades ficticias; HTTP no es apropiado para datos personales reales.

## Administración

Abre /admin/alezak/ventas; si aún no iniciaste sesión, usa /user/login?destination=/admin/alezak/ventas. Mantiene el usuario y contraseña existentes. El panel muestra pedidos registrados, carritos, recibos recientes e importe registrado de los últimos pedidos. Incluye enlaces a productos, pedidos, métodos de pago, emisor del recibo, tienda y cierre de sesión.

En /admin/alezak/recibos/configuracion, escribe la razón social y RUC de 11 dígitos si ya lo conoces. Sin RUC, el recibo indicará Por configurar, sin inventar una identificación tributaria. Los PDF de compras ya emitidas no cambian al configurar el emisor.

Se tradujeron cadenas principales y etiquetas de configuración; algunos textos de extensiones Drupal pueden seguir en inglés. Las traducciones oficiales adicionales pueden actualizarse en /admin/reports/translations y desde Drush, sin ocultar avisos de seguridad.

## Verificar MariaDB desde Ubuntu

```bash
cd ~/alezak-celulares
docker compose exec -T drupal vendor/bin/drush php:script /opt/drupal/web/modules/custom/alezak_shop/scripts/consulta-ultimo-recibo.php
docker compose exec -T drupal vendor/bin/drush php:script /opt/drupal/web/modules/custom/alezak_shop/scripts/consulta-compras.php
```

La primera consulta devuelve el último recibo como JSON desde la BD, incluida la línea de cada producto. La segunda lista compras y carritos. Para entrar en MariaDB (sin mostrar la contraseña):

```bash
docker compose exec db sh -c 'mariadb -u "$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
```

```sql
SELECT order_id, order_number, state, mail, total_price__number, total_price__currency_code
FROM commerce_order
WHERE state NOT IN ('draft','canceled')
ORDER BY order_id DESC LIMIT 1;

SELECT * FROM commerce_payment ORDER BY payment_id DESC LIMIT 1\G
```

Los datos del recibo se almacenan en el campo serializado data del pedido bajo alezak_receipt_v1. No es una tabla de facturación electrónica. El PDF se genera desde esa copia guardada; no necesita guardar archivos públicos.

## Prueba y transición a cobros reales

```bash
docker compose exec -T drupal vendor/bin/drush php:script /opt/drupal/web/modules/custom/alezak_shop/scripts/prueba-pago-recibo.php
```

La prueba hace una compra ficticia, comprueba rechazo, aprobación, registro, privacidad del PDF y no duplicación; elimina solo los datos creados por esa prueba. El paquete contiene el adaptador local de prueba y la interfaz PaymentAuthorizerInterface. No contiene credenciales ni un conector real habilitado o probado.

Para un comercio real en Perú, se debe contratar/configurar un proveedor (por ejemplo Mercado Pago Checkout Pro, con Yape y tarjetas según disponibilidad), implementar la creación del pago desde el importe del pedido en el servidor, verificar la autenticidad de las notificaciones y consultar el pago al proveedor, comparar importe, moneda y pedido, usar idempotencia y recién entonces registrar la venta y emitir el recibo. No se permite confirmar un pago real basándose en el resultado elegido por el navegador. Antes se necesita HTTPS y proteger/actualizar Drupal. El recibo interno no es una boleta, factura ni CPE SUNAT; para facturación electrónica se necesita una integración tributaria independiente.

Las pantallas y los recibos utilizan una redacción comercial limpia y denominan los registros como pedidos o recibos internos. Se mantiene el aviso de ausencia de cargos bancarios y de validez tributaria. Las identificaciones técnicas de la pasarela siguen siendo las mismas para conservar los pedidos y la compatibilidad.
