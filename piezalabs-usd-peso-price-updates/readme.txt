=== PiezaLabs USD to Peso Price Updates for WooCommerce ===
Contributors: preciosaldia
Tags: dolar, dolar blue, precios, bulk price update, argentina
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set a USD base price; peso prices update daily with the dollar rate in Argentina (official, MEP, blue), Uruguay, Chile, Mexico, Colombia, Philippines.

== Description ==

**En español:** carga tus precios en dólares y el plugin los pasa a pesos cada día (Argentina, Uruguay, Chile, México y Colombia). Más abajo hay un video y la explicación completa en español.

**PiezaLabs USD to Peso Price Updates** is built for WooCommerce stores in Argentina, Uruguay, Chile, Mexico, Colombia and the Philippines that sell dollar-priced goods and today update their peso prices by hand every time the exchange rate moves.

Enter a **base price in USD** once for each product (or each variation) and the plugin calculates the price in your store's pesos (ARS, UYU, CLP, MXN, COP or PHP):

price = USD base price × exchange rate × (1 + margin / 100), then applies the rounding you choose.

The interface is in English and fully translatable; translations are provided through translate.wordpress.org.

= Features =

* **Automatic daily rate**: uses the selling rate published by dolarapi.com (official, MEP or blue dollar in Argentina; dollar or eBROU dollar in Uruguay; dollar in Chile and Mexico) or, in Colombia, the official TRM from datos.gov.co and, in the Philippines, the average of central bank rates from frankfurter.dev, and updates prices once a day, without you having to open the dashboard.
* **Preview before applying**: a table with the current and new price of every product, the current and new sale price, and the reason for anything that does not change. If it looks right, apply it with exactly the same rate you previewed.
* **Protection against bad data**: if the rate service does not answer, returns an error, an invalid or ambiguous value, or a rate more than 4 days old (in Colombia, a TRM that is no longer in force), **no price is changed at all** and the error is shown on the plugin screen. If something fails halfway through an update, the products already changed in that run are reverted.
* **Currency check**: a rate from another country is never applied. If the selected rate does not match your store currency, no price is changed and the screen says why.
* **Change limit**: if a price would go up or down by more than the percentage you set (30% by default), that product is left untouched and reported so you can review it.
* **Simple and variable products**: each variation can have its own USD base price; the variable product price range is synced automatically.
* **Bulk load from a spreadsheet**: load the USD base price of many products and variations at once with the CSV importer included in WooCommerce (see the FAQ).
* **Sale prices**: an existing sale price is scaled by the same ratio as the regular price. If it would end up equal to or higher than the regular price, it is left as is and you get a warning.
* **Margin and rounding**: margin in % (can be 0 or negative) and rounding to the nearest integer or up to the next multiple of 10, 100 or 1000.
* **Interest-free installments under the price** (optional): shows, for example, "6 cuotas sin interés de $10.000,00 (CFTEA 0,00 %)" on the product page and, if you want, in product lists. Up to 3 plans, each with its minimum price. It is only text and does not change what is charged.
* **Only touches what you mark**: products without a USD base price are never modified.

Prices are saved through the WooCommerce product API, so price caches and lookup tables stay in sync. Compatible with WooCommerce High-Performance Order Storage (HPOS).

= Philippine peso (PHP) =

Do you buy or price your products in US dollars and sell in Philippine pesos? Set the store currency to PHP, enter each price in dollars once, and the plugin converts USD to PHP and updates your WooCommerce prices every day with the current dollar to peso exchange rate. Customers in the Philippines keep seeing and paying in pesos (₱). The optional installments text can be edited: if you turn it on, remove the "CFTEA" note, which is only required in Argentina.

= Pro add-on =

Everything above is free. A separate paid add-on, [USD to Peso Prices Pro](https://preciosaldia.piezalabs.com/#pro), adds a price history where you can undo the last run, percentage adjustments by category for products priced in pesos, and price endings such as 990. It is sold in Argentine pesos and its site is in Spanish.

= En español =

Cómo se usa, en un minuto (video en español):

https://www.youtube.com/watch?v=dvw0cADWh8k

Plugin para tiendas WooCommerce de Argentina que tienen costos o precios en dólares y quieren actualizar precios sin modificar cada producto a mano. Cargás una vez el precio en dólares de cada producto y el plugin calcula el precio en pesos con el tipo de cambio que elijas (cotización del dólar oficial, MEP o blue), una vez por día. La moneda de la tienda sigue siendo el peso. Podés sumar un margen y redondear los precios al entero o al próximo múltiplo de 10, 100 o 1000. Antes de aplicar, la vista previa muestra qué productos suben, cuáles bajan y cuáles no cambian.

Sirve para mantener una lista de precios en dólares y convertir los dólares a pesos con el dólar de hoy: la actualización de precios corre sola una vez por día. Si tu proveedor te cambia un precio, alcanza con editar el valor en dólares de ese producto: no hace falta cambiar precios en pesos uno por uno, porque el plugin los vuelve a calcular en la próxima corrida.

¿Tenés muchos productos? La carga masiva de precios en dólares se hace con una planilla de Excel o Google Sheets guardada como CSV: una columna con el SKU y otra con el precio en dólares. Se sube con el importador que ya trae WooCommerce (Productos > Importar, con «Actualizar productos existentes» tildado; si la guardaste con Excel en español, poné `;` en «Mostrar opciones avanzadas» > «Delimitador CSV») y también sirve para las variaciones. La columna de precios se llama `Meta: _precios_al_dia_usd_price`.

¿Tus precios ya están en pesos y querés aumentar un porcentaje, por ejemplo para acompañar la inflación? Eso lo hace el complemento Pro (pago): un aumento masivo de precios para subir o bajar todo el catálogo o las categorías que elijas, con vista previa, y se puede deshacer la última corrida.

También sirve como calculadora de cuotas: muestra las cuotas sin interés debajo del precio de cada producto. Cargás la cantidad de cuotas y desde qué precio, y el plugin calcula cuánto es cada una, también en productos variables y con precio de oferta.

La pantalla del plugin está en español de Argentina. Lo que ve tu cliente sale en español. Podés escribirnos en español en el foro de soporte.

**Uruguay, Chile y México:** desde la versión 1.2.0 también sirve para tiendas en peso uruguayo, peso chileno y peso mexicano. Con la moneda de la tienda en UYU, CLP o MXN, el plugin ofrece la cotización del dólar en Uruguay (dólar o dólar eBROU), Chile o México y convierte los precios de dólares a pesos una vez por día. En esos países la pantalla del plugin está por ahora en inglés.

**Colombia:** desde la versión 1.3.0, con la moneda de la tienda en COP, el plugin usa la TRM oficial vigente (Superintendencia Financiera, publicada en datos.gov.co) para pasar los precios de dólares a pesos colombianos. La pantalla está por ahora en inglés.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the `piezalabs-usd-peso-price-updates` folder to `/wp-content/plugins/`, or install the plugin from **Plugins > Add New**, and activate it.
3. Go to **WooCommerce > USD to Peso Prices** and choose the rate, margin, rounding and change limit. Save.
4. In every product you want to manage, fill in **USD base price** (General tab for simple products, or inside each variation).
5. Click **Preview**, check the table and, if everything is right, click **Apply these changes**. From then on, if automatic update is enabled, prices update by themselves once a day.

== Frequently Asked Questions ==

= What happens if the rate service fails or the rate is old? =

No price is changed. The plugin makes a single request; if the connection fails, takes more than 10 seconds, returns an HTTP error, returns something that cannot be read, does not include the selected rate, includes an invalid value or a rate more than 4 days old (in Colombia, a TRM that is no longer in force), the whole update is cancelled and the error is recorded under **WooCommerce > USD to Peso Prices > Status**.

= Which exchange rate does it use? =

The one for your store currency. For Argentina, Uruguay, Chile and Mexico it is the **selling** rate published by dolarapi.com:

* Argentina (ARS): official, MEP (bolsa) or blue dollar, as you choose. The default is the official rate.
* Uruguay (UYU): dollar or eBROU dollar. The default is the first one.
* Chile (CLP) and Mexico (MXN): dollar.

Those are market or bank selling rates, not the official reference rates used for taxes or contracts (such as the Chilean "dólar observado" or the Mexican FIX).

For Colombia (COP) it is the TRM in force that day, the official reference rate certified by the Superintendencia Financiera and published on datos.gov.co. It is not the price at which a bank or exchange house sells dollars: use the margin if you buy at a higher rate. The TRM published for Saturday stays in force through Sunday and, if Monday is a holiday, through Monday.

For the Philippines (PHP) it is the average of the USD to PHP reference rates published by several central banks, including Bangko Sentral ng Pilipinas, as calculated by frankfurter.dev. It is a middle rate, not the BSP official rate nor the price at which a bank sells dollars: use the margin if you buy at a higher rate.

= Can I use it in Peru or another country? =

Not for now. If your store currency is not ARS, UYU, CLP, MXN, COP or PHP, the plugin changes no price and says so on its screen.

= Does it work with variable products? =

Yes. Each variation has its own "USD base price" field, and the variable product price (the range customers see) is synced at the end of each update.

= Can I load the USD prices of many products at once, from a spreadsheet? =

Yes, with the product importer that WooCommerce already includes. Make a CSV file with two columns, the SKU and the USD price, with exactly these headers:

`SKU,Meta: _precios_al_dia_usd_price
SHIRT-01,19.50
SHIRT-02,24`

1. Go to **Products > Import**, choose the file and tick **Update existing products**. If your spreadsheet program separates the columns with semicolons, as Excel does in Spanish, open **Show advanced options** and enter `;` as the CSV delimiter. Products are matched by SKU (or by ID, if you use an **ID** column); variations work too, with their own SKU.
2. Continue and check that the next screen lists your two columns, the second one set to **Import as meta data**. If it lists only one, go back and correct the delimiter: importing like that creates an empty product. Then run the importer. The name, stock and everything else that is not in the file stay as they are.
3. Click **Preview** in **WooCommerce > USD to Peso Prices** before applying. If automatic update is on, the new USD prices are also used in the next daily run.

Write the price without a thousands separator: `1234.50` or `1234,50`, not `1,234.50`. A price such as `1.234` is read as 1.234 dollars, not as one thousand. An empty cell removes the USD price of that product, so leave out the rows you do not want to change. To get a file with the prices you already loaded, use **Products > Export** and tick **Yes, export all custom meta**.

= What about sale prices? =

If a product has a sale price, it is adjusted by the same ratio as the regular price and with the same rounding. If the result would be equal to or higher than the new regular price, the sale price is left unchanged and a warning is shown in the preview and in the status section.

= What is the change limit for? =

So that an odd value cannot change your prices all at once. If the new price differs from the current one by more than the configured percentage (30% by default), that product is not updated and is listed in the report for you to review. A change exactly at the limit is applied. 0 means no limit. A product that has no price yet gets its first price without a limit.

= Will it change my prices without telling me? =

It only changes products where you entered a USD base price. The automatic daily update can be turned off in the settings; you can always see what will happen first with the preview, and every run is recorded with the rate used and what was changed, blocked or skipped.

= Does it handle multiple currencies or show prices in dollars to customers? =

No. The store keeps selling in pesos; the dollar is only the basis for the calculation. It is not a multi-currency plugin.

= Can I show interest-free installments under the price? =

Yes, since 1.1.0. Under **WooCommerce > USD to Peso Prices** enter up to 3 plans (number of installments and minimum price) and turn them on. Each product shows the plan with the most installments that its price reaches, for example "6 cuotas sin interés de $10.000,00 (CFTEA 0,00 %)". It works with any product, with or without a USD base price. It is only text: it does not change the price, the cart or the payment, so enter only the interest-free plans your payment provider already offers. If the variations of a product have different prices, the installments appear when the customer chooses one. Installments with interest are not supported.

= What happens when I uninstall the plugin? =

Deleting the plugin from **Plugins** removes its settings, its run history and the **USD base price** you entered in your products. Peso prices stay as they are at that moment. Simply deactivating it deletes nothing (it only stops the automatic update).

= What are the server requirements? =

WordPress 6.4+, WooCommerce and PHP 7.4+ on a 64-bit server (prices are calculated with exact integer arithmetic). On 32-bit PHP the plugin shows a notice and does nothing. On multisite, uninstalling cleans every site of the network.

= Do I need an account or an API key? =

No. dolarapi.com, datos.gov.co and frankfurter.dev are free public services, and the plugin does not send any data about your store to any server.

= Where can I get support? =

Use the plugin's support forum on wordpress.org or write to preciosaldia@piezalabs.com.

== Screenshots ==

1. Preview before applying: current and new price of each product and variation, the sale price scaled by the same ratio, and a product blocked because the change exceeds the limit.
2. Settings (WooCommerce > USD to Peso Prices): exchange rate (official, MEP or blue dollar), margin, rounding, change limit and automatic daily update, plus the Preview and Update now buttons.
3. "USD base price" field in the General tab of a simple product, next to the regular and sale prices.
4. "USD base price" field in each variation of a variable product.
5. After applying: summary notice, next automatic update and last result, listing the product that was blocked by the change limit.
6. Installments settings: up to 3 plans, each with its minimum price, where to show them and the text.
7. What the customer sees: "6 cuotas sin interés de $26.650,00 (CFTEA 0,00 %)" under the price.

== External services ==

This plugin connects to one of three public services, depending on the rate you selected, to get the dollar rate for your store currency.

**dolarapi.com** (https://dolarapi.com), which publishes dollar exchange rates, for Argentina, Uruguay, Chile and Mexico:

* What is sent: a GET request to `https://dolarapi.com/v1/dolares` (Argentina), `https://uy.dolarapi.com/v1/cotizaciones` (Uruguay), `https://cl.dolarapi.com/v1/cotizaciones` (Chile) or `https://mx.dolarapi.com/v1/cotizaciones` (Mexico), depending on the rate you selected, with no data about the store, its products or its customers (only the technical data of any web connection, such as the server IP address).
* When: when you click **Preview** or **Update now**, and once a day if automatic update is enabled.
* Service website, terms of use and privacy information: https://dolarapi.com

**datos.gov.co** (https://www.datos.gov.co), the open data portal of the Colombian government, only if you select the Colombian TRM:

* What is sent: a GET request to `https://www.datos.gov.co/resource/32sa-8pi3.json` asking for the latest 5 rows, with no data about the store, its products or its customers (only the technical data of any web connection, such as the server IP address).
* When: the same moments as above.
* Data: [TRM, Superintendencia Financiera de Colombia](https://www.datos.gov.co/d/32sa-8pi3), licensed under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Fuente: Portal de Datos Abiertos www.datos.gov.co. Terms of use and privacy: https://herramientas.datos.gov.co/terminos

**frankfurter.dev** (https://frankfurter.dev), a free, open source exchange rate service, only if you select the rate for the Philippines:

* What is sent: a GET request to `https://api.frankfurter.dev/v2/rates?base=USD&quotes=PHP`, with no data about the store, its products or its customers (only the technical data of any web connection, such as the server IP address).
* When: the same moments as above.
* Service website and privacy information: https://frankfurter.dev. Terms: https://frankfurter.dev/license/

The plugin uses no other external services, does no tracking and loads no remote assets.

== Changelog ==

= 1.4.1 =
* Fixed: on phones, the preview table no longer makes the whole screen wider; the table scrolls sideways on its own.

= 1.4.0 =
* New: Philippines. Stores in Philippine pesos (PHP) can use the average of central bank USD to PHP rates, from frankfurter.dev. No changes for the other countries.

= 1.3.0 =
* New: Colombia. Stores in Colombian pesos (COP) can use the official TRM in force, from datos.gov.co. No changes for the other countries.

= 1.2.0 =
* New: dollar rates for stores in Uruguay (UYU), Chile (CLP) and Mexico (MXN). The screen offers the rates of your store currency.
* New: currency check. If the selected rate is not in your store currency, no price is changed. Stores in Argentine pesos work exactly as before.

= 1.1.1 =
* Fix: with block themes such as Twenty Twenty-Five, the installments line was shown next to the price instead of below it.

= 1.1.0 =
* New: interest-free installments under the price, on the product page and optionally in product lists. Up to 3 plans with a minimum price, with an editable text. Off by default; it does not change prices or what is charged.
* The plugin screen now confirms that the settings were saved.

= 1.0.3 =
* The plugin screen now says what the separate Pro add-on does, in one paragraph at the bottom. It is not shown anywhere else in the dashboard, nor when the add-on is active.
* Tested with WooCommerce 11.4.

= 1.0.2 =
* New name: PiezaLabs USD to Peso Price Updates for WooCommerce (slug `piezalabs-usd-peso-price-updates`).
* Translations are no longer bundled: they are loaded from translate.wordpress.org.
* Missing-dependency notices (WooCommerce inactive, 32-bit PHP) are shown only on the Plugins screen and can be dismissed.

= 1.0.1 =
* Fix: two updates started at the same time (the daily update and the "Update now" button, two tabs or two clicks) could both change prices. The update lock is now atomic: only one update changes prices at a time and the other one reports that an update is already running, without changing anything.
* A lock left by an update that was interrupted expires after 10 minutes; long updates keep their lock while they run.
* If an update takes so long that it loses its lock and another update takes over, it stops without undoing its changes blindly (the other update may rely on them): the products are listed under "Last error" for review (all of them, with the IDs of those beyond the first 50), the result of the other update is kept, and running "Update now" again fixes the prices.
* For add-ons: new public class Precios_Al_Dia_Lock (acquire, refresh, release) so that add-ons use the same lock.

= 1.0.0 =
* First release: USD base price for simple products and variations, official/MEP/blue rate from dolarapi.com, margin, rounding, change limit, scaled sale prices, preview, manual and automatic daily update, protection against bad data and clean uninstall.

== Upgrade Notice ==

= 1.4.1 =
The preview table now fits on phones. No changes to prices or rates.

= 1.4.0 =
Adds the dollar rate for stores in Philippine pesos: if you already had the plugin, choose it and save. No changes for other currencies.

= 1.3.0 =
Adds the official TRM for stores in Colombian pesos. No changes for other currencies.

= 1.2.0 =
Adds dollar rates for Uruguay, Chile and Mexico. No changes for stores in Argentine pesos.

= 1.1.1 =
Fixes the installments line shown next to the price in block themes.

= 1.1.0 =
Adds optional interest-free installments under the price. No changes in how prices are calculated or updated.

= 1.0.3 =
No changes in how prices are calculated or updated.

= 1.0.2 =
New name and slug; translations come from translate.wordpress.org.

= 1.0.1 =
Prevents two simultaneous updates from changing prices at the same time. Recommended for everyone.

= 1.0.0 =
First release.
