# PiezaLabs USD to Peso Price Updates for WooCommerce

**Plugin gratis (GPL) para tiendas WooCommerce de Argentina: cargás el precio base en dólares y los precios en pesos se actualizan solos todos los días con el dólar oficial, MEP o blue, con vista previa antes de aplicar.**

- Ficha oficial en wordpress.org: https://wordpress.org/plugins/piezalabs-usd-peso-price-updates/
- Sitio del proyecto (guías y versión Pro): https://preciosaldia.piezalabs.com/?utm_source=github&utm_medium=referral&utm_campaign=n004
- Este repositorio tiene el código del plugin gratis tal como está publicado en wordpress.org (versión 1.1.1).

## Qué hace

Para cada producto (o variación) cargás una vez el **precio base en USD**, y el plugin calcula el precio en pesos:

```
precio = precio base USD × cotización × (1 + margen / 100)   → y después el redondeo que elijas
```

- **Cotización automática diaria**: valor de venta del dólar oficial, MEP (bolsa) o blue publicado por dolarapi.com.
- **Vista previa**: tabla con el precio actual y el nuevo de cada producto (también el de oferta) antes de aplicar, con la misma cotización que viste.
- **Protección ante datos malos**: si dolarapi.com no responde, devuelve un error, un valor inválido o una cotización de hace más de 4 días, **no cambia ningún precio**. Si algo falla a mitad de camino, revierte los productos ya cambiados en esa corrida.
- **Límite de cambio**: si un precio subiría o bajaría más que el porcentaje que fijes (30 % por defecto), ese producto queda sin tocar y se informa.
- **Productos simples y variables**, precios de oferta escalados con la misma proporción, margen en % y redondeo al entero o a múltiplos de 10, 100 o 1000.
- **Cuotas sin interés en la ficha del producto** (desde la 1.1.0, apagado por defecto): muestra bajo el precio, por ejemplo, «6 cuotas sin interés de $ X (CFTEA 0,00 %)», con hasta 3 planes y un precio mínimo para cada uno. Es sólo texto: no cambia el precio ni el cobro, y las cuotas las tiene que ofrecer tu medio de pago.
- **Sólo toca lo que marcás**: un producto sin precio base en USD nunca se modifica. Compatible con HPOS.

La tienda sigue vendiendo en pesos: el dólar es sólo la base del cálculo (no es un plugin multimoneda).

## Instalación

1. Instalá y activá WooCommerce.
2. Desde **Plugins → Añadir nuevo**, buscá «PiezaLabs USD to Peso» (recomendado: recibís las actualizaciones), o copiá la carpeta `piezalabs-usd-peso-price-updates` de este repo en `/wp-content/plugins/`.
3. En **WooCommerce → USD to Peso Prices** elegí cotización, margen, redondeo y límite de cambio.
4. En cada producto completá **USD base price** (pestaña General o dentro de cada variación).
5. **Preview** → revisá la tabla → **Apply these changes**. Desde ahí, con la actualización automática activada, se actualiza solo una vez por día.

Requisitos: WordPress 6.4+, WooCommerce y PHP 7.4+ de 64 bits.

## Guías relacionadas

- [Qué dólar usar para los precios de tu tienda](https://preciosaldia.piezalabs.com/que-dolar-usar-para-los-precios/?utm_source=github&utm_medium=referral&utm_campaign=n004)
- [Actualizar precios de WooCommerce por inflación](https://preciosaldia.piezalabs.com/actualizar-precios-woocommerce-por-inflacion/?utm_source=github&utm_medium=referral&utm_campaign=n004)
- [Precios en dólares en WooCommerce](https://preciosaldia.piezalabs.com/precios-en-dolares-woocommerce/?utm_source=github&utm_medium=referral&utm_campaign=n004)

## Soporte

Preguntas y errores: en el [foro de soporte del plugin en wordpress.org](https://wordpress.org/support/plugin/piezalabs-usd-peso-price-updates/) o por mail a preciosaldia@piezalabs.com. Los *issues* de este repo también se leen.

## Licencia

GPLv2 o posterior (igual que WordPress). Hecho por [PiezaLabs](https://piezalabs.com/).

---

*English: free GPL WooCommerce plugin for Argentine stores — set a USD base price per product and peso prices update daily with the official, MEP or blue dollar rate (dolarapi.com), with preview, a change limit and no changes at all when the rate data is bad. Install it from [wordpress.org](https://wordpress.org/plugins/piezalabs-usd-peso-price-updates/).*
