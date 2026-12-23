# Later Tasks Log

Things found while working on something else, kept here until we reach that master.

**How to use**
- Every task sits under its master and carries a tag, e.g. `[BATCH]`. Search the tag to get everything for that master.
- If a task touches other masters, they are listed under "Also touches" with their tags, so a tag search still finds it.
- IDs never change and are never reused. New task = next free number.
- Status: ⬜ open · 🔧 in progress · ✅ done (add date and branch) · ❌ dropped (add reason)

**Next free ID: L-023**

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
| L-017 | ⬜ | **High.** Make "Vat & TAX" view only on add/edit product and show the rate from the tax masters. **Order matters:** bills are still charged from this box (`product_taxes`), so first make billing use Tax Master, then lock the box. Locking it first would give new products 0% tax. Before switching: 42 products differ from their HSN Master rate, 152 have an HSN that is not in HSN Master, and Tax Master has only 6 rows, some of them test rows (counts from the 2026-11-27 check, F20/F21) | `create.blade.php`, `edit.blade.php`, `ProductTaxService.php`, `tax_calculation` in `CartUtility.php` and the other places that read `product->taxes` | `[HSN-TAX]` `[ORDER]` `[INVOICE]` `[STOREFRONT]` `[APP]` | 2026-12-23 |
| L-018 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done:** fields are view only, old discounts stay saved but unused (Flash Deal and Category-wise discounts too). `LEGACY_DISCOUNTS_ENABLED=true` brings them back. Original task: **High.** Make discount view only on add/edit product and show the active Discount Master rows. Covers the Discount box and the discount fields inside the Flash Deal box. Before locking: 638 products have their own discount today. Decide whether to move those into Discount Master or end them. Also decide whether Flash Deal and Category-wise Discount may still set a product discount, and what happens to the discount on each batch | `create.blade.php`, `edit.blade.php`, `ProductFlashDealService.php`, `ProductService.php` | `[DISCOUNT]` `[FLASH-DEAL]` `[CATEGORY]` `[BATCH]` | 2026-12-23 |

## Discount Master `[DISCOUNT]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-001 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: Batchwise discount is missing on product cards. Test: card ₹26.54, customer pays ₹21.67 | `resolveLowestListingPriceForStock` in `app/Http/Helpers.php` only looks at lots that have their own discount | `[BATCH]` `[STOREFRONT]` | 2026-12-23 |
| L-002 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: Cards show "Product 2% OFF" and "Batch 20% OFF" together when only one applies. A productwise discount is also labelled "Batch". The product page breakdown has the same problem in the code | `product_box_1`, `product_box_2`, `product_box_ready_list`, `frontend/layouts/app.blade.php` | `[STOREFRONT]` | 2026-12-23 |
| L-003 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: Product page "Discount Applied" badge never appears. Nothing switches it on | `#combined-discount-badge` in `product_details/details.blade.php` | `[STOREFRONT]` | 2026-12-23 |
| L-004 | 🔧 | **Partly done:** Amountwise and Couponwise now come off the bill (`app/Services/BillOffers.php`). Left: Scheme and Pointwise rows can be saved but never change a bill. Decide what each should do | `activeRows` in `app/Services/MasterPricing.php` | `[COUPON]` `[ORDER]` | 2026-12-23 |
| L-005 | ⬜ | Quantity offers are not shown on cards, which only show the price for 1 piece | `product_listing_discount_breakdown` in `app/Http/Helpers.php` | `[STOREFRONT]` | 2026-12-23 |
| L-006 | 🔧 | **Partly done:** order lines now save the offer ID and type once `sqlupdates/order_details_discount_master.sql` has been run. Left: decide whether to print the offer code on the invoice. Original task: The discount ID is not saved on the order or named on the invoice | `app/Services/OrderPlacementService.php`, `invoice2.blade.php` | `[ORDER]` `[INVOICE]` | 2026-12-23 |
| L-021 | ⬜ | Mobile app cart and orders do not use Amountwise or Couponwise offers yet; only the website and Add Order do. Do with L-014 before turning the app on | `Api/V2/CheckoutController.php`, `CartController.php`, `OrderController.php` | `[APP]` `[COUPON]` `[ORDER]` | 2026-12-23 |
| L-022 | ⬜ | Discount Master coupons have no use limit, so one customer can use a code on every order until it ends. Decide if a limit is needed | `app/Services/BillOffers.php` | `[COUPON]` | 2026-12-23 |

## Batch Master `[BATCH]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-007 | ⬜ | List shows expired offers: 13 batches of SKU id 4692 hold 9%, 5% and 23%, but those offers ended in October | `attachListingDiscounts` in `BatchMasterController.php` has no date check, and old values are saved on the rows | `[DISCOUNT]` | 2026-12-23 |
| L-020 | ⬜ | Invoice prints the product's old expiry (DOTMEC shows 01-25) when the batch has no expiry saved. 1,620 in-stock batches have none. Print a dash instead, and get the real dates | Line 650 of `resources/views/backend/invoices/invoice2.blade.php` | `[INVOICE]` | 2026-12-23 |

## Coupon `[COUPON]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-008 | ⬜ | Coupons page advertises "150% OFF" (`WELCOME150` is set to 150 percent, `CART200` to 200 percent). Ask whether these should be rupees. Data fix goes in `sqlupdates/` | `/coupons` | `[STOREFRONT]` | 2026-12-23 |

## Orders and invoice `[ORDER]` `[INVOICE]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-009 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done:** the invoice prints what was charged. Original task: **High.** Invoice amounts can change after the sale when the batch discount is changed. Test on order 36: ₹13,258.62 taxable printed, ₹13,158.94 charged | `$splitDiscount` in `invoice2.blade.php`, `splitInvoice2Discount` in `OrderPlacementService.php` | `[INVOICE]` `[BATCH]` `[DISCOUNT]` | 2026-12-23 |
| L-010 | ✅ 2026-12-23 `sabir/discount-master-only` | **Done.** Original task: **High.** Add Order loses the Discount Master discount when the rate is typed. Test: ₹657.91 instead of ₹537.06 | `discountBackendBasePrice` in `OrderPlacementService.php` | `[DISCOUNT]` | 2026-12-23 |

## Storefront `[STOREFRONT]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-011 | ⬜ | Search suggestions can show a wrong price. Test: ₹10.14 shown, real price ₹18.28 | `ajax_search`, `search_content.blade.php`. Cause not confirmed yet | `[PRICE]` | 2026-12-23 |
| L-012 | ⬜ | "Discount % High to Low" sorting ignores Discount Master and batch discounts | `Search2Controller.php`, `discount-desc` | `[DISCOUNT]` `[BATCH]` | 2026-12-23 |
| L-013 | ⬜ | Small display gaps: the crossed-out old price on cards is hidden, and the cart does not mention the discount. Ask whether both should show | `product_box_*`, cart page | `[DISCOUNT]` | 2026-12-23 |
| L-019 | ⬜ | Product page logs a browser error "License expired". The page still works. Find which add-on it comes from | Console on `/product/dotmec-8`. Source not found yet | — | 2026-12-23 |

## Mobile app `[APP]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-014 | ⬜ | App size price is wrong: ₹6.09 instead of ₹14.92. It ignores customer price lists, batches and Discount Master. The app connection is off locally, so fix this before turning it on | `getPrice` in `Api/V2/ProductController.php` | `[PRICE]` `[BATCH]` `[DISCOUNT]` | 2026-12-23 |

## Purchase History `[PURCHASE-HISTORY]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-015 | ⬜ | Disc % is nearly empty: 2 of 58,818 records have a value. Check whether the import missed it or the source file had none | `/admin/purchase-history-report` | — | 2026-12-23 |

## Payment `[PAYMENT]`

| ID | Status | Task | Where | Also touches | Added |
|---|---|---|---|---|---|
| L-016 | ⬜ | A route points to `MyFatoorahController`, which was reported as not existing when routes were listed. Check the route, then fix or remove it | Error in `storage/logs/laravel-2026-12-23.log` | — | 2026-12-23 |
