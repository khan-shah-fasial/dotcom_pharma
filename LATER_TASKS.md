# Later Tasks Log

Things found while working on something else, kept here until we reach that master.

**How to use**
- Every task sits under its master and carries a tag, e.g. `[BATCH]`. Search the tag to get everything for that master.
- If a task touches other masters, they are listed under "Also touches" with their tags, so a tag search still finds it.
- IDs never change and are never reused. New task = next free number.
- Status: ⬜ open · 🔧 in progress · ✅ done (add date and branch) · ❌ dropped (add reason)

**Next free ID: L-035**

## Tags

| Group | Tags |
|---|---|
| Product masters | `[PRODUCT]` `[CATEGORY]` `[GROUP]` `[COMPANY]` `[BRAND]` `[ATTRIBUTE]` `[WEIGHT-DIM]` `[BATCH]` `[HSN-TAX]` `[DISCOUNT]` `[PRICE]` `[WARRANTY-NOTE]` `[SIZE-CHART]` `[FLASH-DEAL]` `[COUPON]` |
| Customer and account | `[ACCOUNT]` `[TRANSPORT]` `[DELIVERY-PORT]` `[LOCATION]` `[SHIPPING]` `[SERIES]` `[COMPANY-CONFIG]` `[STAFF-ROLES]` |
| CRM | `[CONTACT]` `[LEAD]` |
| Not a master | `[ORDER]` `[INVOICE]` `[STOREFRONT]` `[APP]` `[PURCHASE-HISTORY]` `[PAYMENT]` |

---

## Product page `[PRODUCT]`

**Decision (2026-12-23):** tax is managed only in Tax Master and discounts only in Discount Master. The product page shows them, view only.

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-017 | ✅ 2026-12-30 `sabir/live` | **Done:** the "Vat & TAX" box is off the add/edit product forms (admin and seller). Tax now comes from the HSN code: Tax Master first, then HSN Master (`app/Services/MasterTax.php`). Old saved tax is kept in `product_taxes` and charged only while neither master has a rate. The digital product forms still have the old box (no digital products today). Original task: **High.** Make "Vat & TAX" view only on add/edit product and show the rate from the tax masters. **Order matters:** bills are still charged from this box (`product_taxes`), so first make billing use Tax Master, then lock the box. Locking it first would give new products 0% tax. Before switching: 42 products differ from their HSN Master rate, 152 have an HSN that is not in HSN Master, and Tax Master has only 6 rows, some of them test rows (counts from the 2026-11-27 check, F20/F21) | `create.blade.php`, `edit.blade.php`, `ProductTaxService.php`, `tax_calculation` in `CartUtility.php` and the other places that read `product->taxes` | `[HSN-TAX]` `[ORDER]` `[INVOICE]` `[STOREFRONT]` `[APP]` | 2026-12-23 |
| L-018 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done:** fields are view only, old discounts stay saved but unused (Flash Deal and Category-wise discounts too). `LEGACY_DISCOUNTS_ENABLED=true` brings them back. Original task: **High.** Make discount view only on add/edit product and show the active Discount Master rows. Covers the Discount box and the discount fields inside the Flash Deal box. Before locking: 638 products have their own discount today. Decide whether to move those into Discount Master or end them. Also decide whether Flash Deal and Category-wise Discount may still set a product discount, and what happens to the discount on each batch | `create.blade.php`, `edit.blade.php`, `ProductFlashDealService.php`, `ProductService.php` | `[DISCOUNT]` `[FLASH-DEAL]` `[CATEGORY]` `[BATCH]` | 2026-12-23 |

## Discount Master `[DISCOUNT]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-001 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: Batchwise discount is missing on product cards. Test: card ₹26.54, customer pays ₹21.67 | `resolveLowestListingPriceForStock` in `app/Http/Helpers.php` only looks at lots that have their own discount | `[BATCH]` `[STOREFRONT]` | 2026-12-23 |
| L-002 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: Cards show "Product 2% OFF" and "Batch 20% OFF" together when only one applies. A productwise discount is also labelled "Batch". The product page breakdown has the same problem in the code | `product_box_1`, `product_box_2`, `product_box_ready_list`, `frontend/layouts/app.blade.php` | `[STOREFRONT]` | 2026-12-23 |
| L-003 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: Product page "Discount Applied" badge never appears. Nothing switches it on | `#combined-discount-badge` in `product_details/details.blade.php` | `[STOREFRONT]` | 2026-12-23 |
| L-004 | ✅ 2026-12-24 `sabir/live` | **Done.** Scheme offers give free goods in the cart and on the bill (once per bill, the slab reached; the free goods can be another product). Pointwise offers are saved on the order and paid into the wallet when it is paid, 1 point = 1 rupee. The old scheme number on each size no longer gives anything | `MasterPricing::scheme`, `app/Services/SchemeOffers.php`, `BillOffers::points`, `WalletRewardService::creditPoints` | `[COUPON]` `[ORDER]` `[PAYMENT]` | 2026-12-23 |
| L-005 | 🔧 | **Partly done 2026-12-24:** cards now price at the size's minimum order quantity, so an offer that starts there shows. Left: an offer that only starts at a higher quantity is still not mentioned on cards | `resolveLowestListingPriceForStock` in `app/Http/Helpers.php` | `[STOREFRONT]` | 2026-12-23 |
| L-006 | 🔧 | **Partly done:** order lines now save the offer ID and type once `sqlupdates/order_details_discount_master.sql` has been run. Left: decide whether to print the offer code on the invoice. Original task: The discount ID is not saved on the order or named on the invoice | `app/Services/OrderPlacementService.php`, `invoice2.blade.php` | `[ORDER]` `[INVOICE]` | 2026-12-23 |
| L-021 | ✅ 2026-12-24 `sabir/live` | **Done:** app cart, coupon box, coupon list and orders use Amountwise, Couponwise, Scheme and Pointwise offers like the website | `Api/V2/CheckoutController.php`, `CartController.php`, `OrderController.php`, `CouponController.php` | `[APP]` `[COUPON]` `[ORDER]` | 2026-12-23 |
| L-022 | ⬜ | Discount Master coupons have no use limit, so one customer can use a code on every order until it ends. Decide if a limit is needed | `app/Services/BillOffers.php` | `[COUPON]` | 2026-12-23 |

**Decisions (2026-12-24):** Discount Master is the only source of discounts everywhere. Old Coupons, Flash Deals and Category-wise Discount are switched off and hidden (`LEGACY_DISCOUNTS_ENABLED=true` brings the old screens and old product discounts back; old coupon codes stay off either way). Scheme free goods are given once per bill. Points become wallet money. Staff may still type their own discount, Amountwise amount or rate on Add Order. Wallet gift rewards, referral reward and Today's Deal stay as they are.

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-023 | ⬜ | "You save" lines are measured from MRP, not from a Discount Master offer: product page "Total You Save", invoice "You save" and "Average discount", customer "Total Saved" page. Decide whether they stay, change to the offer only, or go | `frontend/layouts/app.blade.php`, `invoice2.blade.php`, `PurchaseHistoryController::spendAndSave` | `[STOREFRONT]` `[INVOICE]` | 2026-12-24 |
| L-024 | ⬜ | Seller panel and digital product forms still have discount boxes (saved but unused, no notice), and the seller order page has no Bill Discount row. **Added 2026-12-28:** the seller product form still shows batch rows and Scheme Free Qty, and they are no longer saved. Sellers are switched off today; fix before turning them on | `seller/product/products/*`, `backend/product/digital_products/*`, `seller/orders/show.blade.php` | `[PRODUCT]` `[ORDER]` | 2026-12-24 |
| L-026 | ⬜ | Points paid into the wallet are not taken back when a paid order is later cancelled or refunded (wallet gift rewards behave the same). Decide if they should be | `WalletRewardService::creditPoints` | `[PAYMENT]` `[ORDER]` | 2026-12-24 |
| L-027 | ⬜ | Old discount data is still saved but unused: product discounts (638 locally), old coupons, flash deals, the scheme number on sizes and lots. Remove with a file in `sqlupdates/` once the client confirms nothing is needed from it | `products`, `product_batches`, `product_stocks`, `coupons`, `flash_deals` | `[PRODUCT]` `[COUPON]` `[FLASH-DEAL]` | 2026-12-24 |

## Weight And Dimension Master `[WEIGHT-DIM]`

**Done 2026-12-24 on `sabir/live`:** this master is the only source of weight, size, pack and minimum order quantity. The product add and edit grids show them view only and never save them; the storefront shipping charge, product page, Stock Report, Product And Price List and invoice read the master only, with nothing borrowed from the product; an order saves its net weight and volume when placed, so its invoice does not change later.

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-029 | ⬜ | **Data.** 1,676 of 2,256 sizes on sale have no usable piece weight in the master locally (1,191 blank, 485 under 2 g, which is a placeholder or a weight typed in kg). Courier booking and the shipping charge guess 0.21 kg a piece for those. Get the real weights; once filled, decide whether the guess should go | `ShipmentPackage::DEFAULT_ITEM_WEIGHT_KG`, Weight And Dimension Master | `[SHIPPING]` | 2026-12-24 |
| L-030 | ⬜ | **Data.** 343 sizes hold the 1 x 1 x 1 placeholder size and only 98 have a gross weight. Net weight is used for the parcel when gross is blank | Weight And Dimension Master | `[SHIPPING]` | 2026-12-24 |
| L-031 | ⬜ | Old weight fields are still saved but unused: `products.weight` and the text in `products.product_weight_vol`. Remove with a file in `sqlupdates/` once the client confirms | `products` | `[PRODUCT]` | 2026-12-24 |
| L-032 | ⬜ | Mobile app orders do not save net weight and volume on the order (website and Add Order do), and the seller app still returns the old product weight. Do before turning the app or sellers on | `Api/V2/OrderController.php`, `Resources/V2/Seller/ProductDetailsCollection.php` | `[APP]` | 2026-12-24 |
| L-033 | ✅ 2026-12-28 `sabir/live` | **Done:** the box is removed from the add and edit grid and a product save no longer reads it. Original task: The product add and edit grid still has a "Scheme Free Qty" box. Free goods come from Discount Master now, so the box does nothing. Make it view only or remove it | `sku_combinations.blade.php`, `sku_combinations_edit.blade.php` | `[DISCOUNT]` `[PRODUCT]` | 2026-12-24 |

## Batch Master `[BATCH]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-007 | ✅ 2026-12-24 `sabir/live` | **Done:** the list shows only offers running today and no longer falls back to the percent saved on the lot. Original task: list shows expired offers (13 batches of SKU id 4692) | `attachListingDiscounts` in `BatchMasterController.php` | `[DISCOUNT]` | 2026-12-23 |
| L-020 | ⬜ | Invoice prints the product's old expiry (DOTMEC shows 01-25) when the batch has no expiry saved. 1,620 in-stock batches have none. Print a dash instead, and get the real dates | Line 650 of `resources/views/backend/invoices/invoice2.blade.php` | `[INVOICE]` | 2026-12-23 |
| L-034 | ✅ 2026-12-28 `sabir/live` | **Done:** saving a batch in Batch / Lot Master now makes or updates the lot the shop sells from (code, months, MRP, stock, COA, price lists), and the master row shows the lot's real stock. A new product is still published by hand from the product list. Original task: **High. Do before this goes live.** No screen can add a new lot or new stock now. The batch rows left the product form on 2026-12-28, and Batch / Lot Master only copies MRP and the price lists onto a lot that already exists: it does not make the lot, and its stock, months and COA do not reach the lot the shop sells from. Make Batch / Lot Master create and update the sold lot (code, months, MRP, stock, COA, price lists), then let a new product be published once it has a lot | `MasterPricing::pushBatchMasterToLot`, `BatchMasterController.php`, `ProductStockService.php` | `[PRODUCT]` `[ORDER]` `[STOREFRONT]` | 2026-12-28 |

## Coupon `[COUPON]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-008 | ❌ 2026-12-24 | **Dropped:** the Coupons page now lists Discount Master coupons only, so `WELCOME150` and `CART200` are no longer shown or accepted | `/coupons` | `[STOREFRONT]` | 2026-12-23 |

## Orders and invoice `[ORDER]` `[INVOICE]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-009 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done:** the invoice prints what was charged. Original task: **High.** Invoice amounts can change after the sale when the batch discount is changed. Test on order 36: ₹13,258.62 taxable printed, ₹13,158.94 charged | `$splitDiscount` in `invoice2.blade.php`, `splitInvoice2Discount` in `OrderPlacementService.php` | `[INVOICE]` `[BATCH]` `[DISCOUNT]` | 2026-12-23 |
| L-010 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: **High.** Add Order loses the Discount Master discount when the rate is typed. Test: ₹657.91 instead of ₹537.06 | `discountBackendBasePrice` in `OrderPlacementService.php` | `[DISCOUNT]` | 2026-12-23 |

## Storefront `[STOREFRONT]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-011 | ✅ 2026-12-24 `sabir/live` | **Done.** Cause: the suggestion query did not load whether the product has sizes, so it was priced from the product row and that wrong price was also cached for the cards. Cards, suggestions and the product page now use one price | `ajax_search` in `Search2Controller.php`, `listing_price_pair` in `app/Http/Helpers.php` | `[PRICE]` | 2026-12-23 |
| L-012 | ✅ 2026-12-24 `sabir/live` | **Done:** the sort uses the Discount Master offer on each product | `orderByDiscountMasterOffer` in `Search2Controller.php`, `MasterPricing::percentByProduct` | `[DISCOUNT]` `[BATCH]` | 2026-12-23 |
| L-013 | ⬜ | Small display gaps: the crossed-out old price on cards is hidden, and the cart does not mention the discount. Ask whether both should show | `product_box_*`, cart page | `[DISCOUNT]` | 2026-12-23 |
| L-019 | ⬜ | Product page logs a browser error "License expired". The page still works. Find which add-on it comes from | Console on `/product/dotmec-8`. Source not found yet | — | 2026-12-23 |

## Mobile app `[APP]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-014 | ✅ 2026-12-24 `sabir/live` | **Done:** the app price uses the same calculation as the website and a signed-in app customer gets their own price list (`PriceForApiUser`). The app is still switched off; see L-025 before turning it on | `getPrice` in `Api/V2/ProductController.php` | `[PRICE]` `[BATCH]` `[DISCOUNT]` | 2026-12-23 |

| L-025 | ⬜ | **Before turning the app on:** the local `personal_access_tokens` table has no `expires_at` column, so app sign-in fails with a database error. Check the live table and add the column with a file in `sqlupdates/` if it is missing there too | `personal_access_tokens` | — | 2026-12-24 |

## Purchase History `[PURCHASE-HISTORY]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-015 | ⬜ | Disc % is nearly empty: 2 of 58,818 records have a value. Check whether the import missed it or the source file had none | `/admin/purchase-history-report` | — | 2026-12-23 |

## Payment `[PAYMENT]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-028 | ✅ 2026-12-24 `sabir/live` | **Done:** the reward is paid first and the message to the customer is sent after, so a message that cannot be saved or sent no longer undoes the reward or makes Add Order say "Unable to create order". The missing notification type is added by `sqlupdates/notification_type_wallet_reward.sql` (run it on live). Original task: a paid order big enough for a wallet gift reward failed at the reward step ("notification_type_id cannot be null"); seen on order DP-S-26-27-6 | `WalletRewardService::applyReward`, `app/Notifications/WalletRewardCredited.php` | `[ORDER]` | 2026-12-24 |
| L-016 | ⬜ | A route points to `MyFatoorahController`, which was reported as not existing when routes were listed. Check the route, then fix or remove it | Error in `storage/logs/laravel-2026-12-23.log` | — | 2026-12-23 |
