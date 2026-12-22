=== PiezaLabs USD to Peso Price Updates for WooCommerce ===
Contributors: preciosaldia
Tags: dolar, dolar blue, precios, woocommerce, argentina
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set a base price in US dollars and your peso prices update every day with the Argentine official, MEP or blue dollar rate. With preview.

== Description ==

**PiezaLabs USD to Peso Price Updates** is built for Argentine WooCommerce stores that sell dollar-priced goods and today update their peso prices by hand every time the exchange rate moves.

Enter a **base price in USD** once for each product (or each variation) and the plugin calculates the price in Argentine pesos:

`price = USD base price × exchange rate × (1 + margin / 100)`, then applies the rounding you choose.

The interface is in English and fully translatable; translations are provided through translate.wordpress.org.

= Features =

* **Automatic daily rate**: uses the selling rate of the official, MEP (bolsa) or blue dollar published by dolarapi.com and updates prices once a day, without you having to open the dashboard.
* **Preview before applying**: a table with the current and new price of every product, the current and new sale price, and the reason for anything that does not change. If it looks right, apply it with exactly the same rate you previewed.
* **Protection against bad data**: if dolarapi.com does not answer, returns an error, an invalid or ambiguous value, or a rate older than 4 days, **no price is changed at all** and the error is shown on the plugin screen. If something fails halfway through an update, the products already changed in that run are reverted.
* **Change limit**: if a price would go up or down by more than the percentage you set (30% by default), that product is left untouched and reported so you can review it.
* **Simple and variable products**: each variation can have its own USD base price; the variable product price range is synced automatically.
* **Sale prices**: an existing sale price is scaled by the same ratio as the regular price. If it would end up equal to or higher than the regular price, it is left as is and you get a warning.
* **Margin and rounding**: margin in % (can be 0 or negative) and rounding to the nearest integer or up to the next multiple of 10, 100 or 1000.
* **Interest-free installments under the price** (optional): shows, for example, "6 cuotas sin interés de $10.000,00 (CFTEA 0,00 %)" on the product page and, if you want, in product lists. Up to 3 plans, each with its minimum price. It is only text and does not change what is charged.
* **Only touches what you mark**: products without a USD base price are never modified.

Prices are saved through the WooCommerce product API, so price caches and lookup tables stay in sync. Compatible with WooCommerce High-Performance Order Storage (HPOS).

= Pro add-on =

Everything above is free. A separate paid add-on, [USD to Peso Prices Pro](https://preciosaldia.piezalabs.com/#pro), adds a price history where you can undo the last run, percentage adjustments by category for products priced in pesos, and price endings such as 990.

= En español =

Plugin para tiendas WooCommerce de Argentina que quieren actualizar precios sin hacerlo a mano. Cargás una vez el precio en dólares de cada producto y el plugin calcula el precio en pesos con la cotización del dólar oficial, MEP o blue, una vez por día. Antes de aplicar, la vista previa muestra qué productos suben, cuáles bajan y cuáles no cambian.

¿Tus precios ya están en pesos y querés aumentar un porcentaje, por ejemplo para acompañar la inflación? Eso lo hace el complemento Pro, por categoría, con vista previa, y se puede deshacer la última corrida.

También sirve como calculadora de cuotas: muestra las cuotas sin interés debajo del precio de cada producto. Cargás la cantidad de cuotas y desde qué precio, y el plugin calcula cuánto es cada una, también en productos variables y con precio de oferta.

La pantalla del plugin está en español de Argentina, salvo la sección nueva de cuotas, que por ahora está en inglés. Lo que ve tu cliente sale en español. Podés escribirnos en español en el foro de soporte.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the `piezalabs-usd-peso-price-updates` folder to `/wp-content/plugins/`, or install the plugin from **Plugins > Add New**, and activate it.
3. Go to **WooCommerce > USD to Peso Prices** and choose the rate, margin, rounding and change limit. Save.
4. In every product you want to manage, fill in **USD base price** (General tab for simple products, or inside each variation).
5. Click **Preview**, check the table and, if everything is right, click **Apply these changes**. From then on, if automatic update is enabled, prices update by themselves once a day.

== Frequently Asked Questions ==

= What happens if dolarapi.com fails or the rate is old? =

No price is changed. The plugin makes a single request; if the connection fails, takes more than 10 seconds, returns an HTTP error, returns something that cannot be read, does not include the selected rate, includes an invalid value or a date older than 4 days, the whole update is cancelled and the error is recorded under **WooCommerce > USD to Peso Prices > Status**.

= Which exchange rate does it use? =

The **selling** rate of the official, MEP (bolsa) or blue dollar, as you choose, as published by dolarapi.com. The default is the official rate.

= Does it work with variable products? =

Yes. Each variation has its own "USD base price" field, and the variable product price (the range customers see) is synced at the end of each update.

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

No. dolarapi.com is a free public service, and the plugin does not send any data about your store to any server.

= Where can I get support? =

Use the plugin's support forum on wordpress.org or write to preciosaldia@piezalabs.com.

== Screenshots ==

1. Settings (WooCommerce > USD to Peso Prices): exchange rate (official, MEP or blue dollar), margin, rounding, change limit and automatic daily update, plus the Preview and Update now buttons.
2. Preview before applying: current and new price of each product and variation, the sale price scaled by the same ratio, and a product blocked because the change exceeds the limit.
3. "USD base price" field in the General tab of a simple product, next to the regular and sale prices.
4. "USD base price" field in each variation of a variable product.
5. After applying: summary notice, next automatic update and last result, listing the product that was blocked by the change limit.
6. Installments settings: up to 3 plans, each with its minimum price, where to show them and the text.
7. What the customer sees: "6 cuotas sin interés de $26.650,00 (CFTEA 0,00 %)" under the price.

== External services ==

This plugin connects to **dolarapi.com** (https://dolarapi.com), a public service that publishes Argentine dollar exchange rates, to get the selling rate of the official, MEP or blue dollar.

* What is sent: a GET request to `https://dolarapi.com/v1/dolares`, with no data about the store, its products or its customers (only the technical data of any web connection, such as the server IP address).
* When: when you click **Preview** or **Update now**, and once a day if automatic update is enabled.
* Service website, terms of use and privacy information: https://dolarapi.com

The plugin uses no other external services, does no tracking and loads no remote assets.

== Changelog ==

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
