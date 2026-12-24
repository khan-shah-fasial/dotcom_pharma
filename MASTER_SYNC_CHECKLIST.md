# Master ↔ Product / Customer / Order Sync — Test Checklist

Date: 2026-11-27, updated 2026-12-01 · Branch: `sabir/dims`, then the `sabir/master-sync-*` fix branches

**How to use:** for each master, run four checks on every link listed below it:
1. **Create:** a new master record shows up in every dropdown or search listed.
2. **Edit:** renaming or changing a value updates every screen that uses it. Old orders and invoices should keep the value they were saved with.
3. **Deactivate:** an inactive record drops out of *new* selections, but an existing product, customer or order that uses it still shows it on its edit screen.
4. **Delete:** deleting a record that is in use is blocked with a clear message. A record nothing uses deletes cleanly.

Mark each box ✅ pass / ❌ fail and add a short note.

**Status key (as of round 7, 2026-12-01):** ✅ pass · 🔧 was failing, fixed (finding and round named) · ❌ still failing, see the finding · ⚠️ works, but there's a data gap or risk · ⏳ UI: not yet checked, needs a click-through in the admin or storefront. Every box has a status now. What's left is in **Still open after round 7** at the end.

---

## A. Product masters

### 1. Category (`categories.index`)
- ⏳ UI New category appears in Add/Edit Product → Category (main + multi `product_categories`)
- ⏳ UI Category tree / parent change reflected on storefront menu, category listing page, filters (`Api/V2/FilterController`)
- ⏳ UI Category attributes (category create/edit → attributes) drive attribute options on product form
- ❌ Size Chart linked to category shows on product detail page — F31: both size charts point at deleted categories; SQL removes them
- ⏳ UI Category Based Discount (`categories_wise_product_discount`) applies to all products in the category
- ⚠️ Tax Master `applied_on_category` picks up the category — F20: Tax Master only decides tax-free; the old product tax is what is charged
- ❌ Discount Master `applied_on = category` lists the category and applies in cart — F23: Discount Master is not applied anywhere
- ⏳ UI Company Master ↔ category mapping (`Company::categories`) shows correctly
- 🔧 Delete category with products → blocked / products not orphaned — F1, round 1
- ⏳ UI Bulk import (Product Bulk Upload) resolves category by name/ID

### 2. Medical Group (`groups.index`)
- ⚠️ New group in product form (main `group_id` + multi `product_groups`) — F5: no groups exist locally
- ⚠️ Storefront search/filter by group (`Search2Controller`) — F5
- ⚠️ Tax Master `applied_on_group` resolves group — F20
- ❌ Discount Master `applied_on = group` works in cart and on order — F23
- ⚠️ Group rename reflected in reports (`ReportController`) — F5
- 🔧 Delete group in use → blocked — F6, round 1

### 3. Company Master (`companies.index`)
- ⏳ UI Company appears in product form → Company attribution (marketed by / manufactured by / imported by)
- ✅ Company shows on storefront product detail (`frontend/product_details/details`) — F9; round 6 product pages
- ✅ Brand ↔ Company link (`Company::brands`, Brand form) correct — F9
- ✅ Batch / Lot Master company dropdown lists companies (`company_id`, marketed_by, import_by, manufactured_by) — F9 (no orphans)
- ❌ Discount Master company filter works — F23
- ⏳ UI Customer registration / Account Master → "Seller company" dropdown (`sellerCompanies`)
- ✅ Order / invoice uses company logo, stamp, sign, address — invoice renders (InvoiceRenderSmokeTest); state from billing company, F22
- ⏳ UI Product list search by company name (ProductController search) works
- ⏳ UI Country / State / City on company use Location masters
- 🔧 Delete company in use (products, batches, brands) → blocked — F8, round 1

### 4. Brand (`brands.index`, Brand Bulk Import)
- ✅ Brand appears in product form, storefront brand page, brand filter, search suggestions — round 6 brand pages; ⚠️ F13 only 18 products have a brand
- 🔧 Brand bulk import → brands usable in product bulk import — F11, round 1
- ✅ Brand linked to Company shows the right company — F12
- 🔧 Delete brand in use → blocked / handled — F10, round 1

### 5. Attribute & Colors (`attributes.index`, `colors`)
- ⏳ UI New attribute value appears in product variant generator
- ⏳ UI Variants (product_stocks) created per attribute combo; storefront variant selector works — pages open (round 6); the JS variant picker was not run
- ✅ Attribute filter on listing page (`SearchController`) — round 6 category filter
- ⏳ UI Stock export (`ProductStocksExport`) shows attribute values
- 🔧 Deleting attribute value used by a variant → handled — F14, round 3

### 6. Weight And Dimension Master (`products.dimensions`)
- ⏳ UI Every product variant (`product_stocks`) is listed, filtered by category/brand
- ⏳ UI Piece gross / outer net / buffer per case saved to `product_stock_dimensions`
- ⏳ UI "Same As" copy works between variants
- 🔧 2026-12-24: the storefront carrier charge now reads the master (`ShipmentPackage::lineWeightKg`). Was: ⚠️ Weight feeds shipping charge (carrier weight ranges) at checkout — F18: storefront carrier charge ignores the master (dormant, flat rate)
- ✅ Weight feeds courier booking (Delhivery / Bluedart / DHL) and e-way bill — F18 courier packages use the master; ⚠️ F17 coverage
- ⏳ UI New variant added to a product → appears in Dimension master

### 7. Batch / Lot Master (`batch_masters.index`)
- ❌ Batch lists only existing product + variant (`product_id`, `product_stock_id`) — F19: Batch Master is separate from the sold lots
- ❌ Batch MRP / role prices (PTS, PTR, PTD, Govt, Export, B2C) show per customer type on storefront and in cart — F19 for Batch Master; sale-lot role prices ✅ E2E-1/2
- ❌ Customer type → correct role price (B2C sees `customer`, PTR customer sees `ptr`, etc.) — F27: price follows user_subtype, not customer type
- ⏳ UI Expiry date: expired batch not sold; FEFO allocation in cart (`cart_details`)
- 🔧 Qty decreases on order placement (`OrderPlacementService` lockForUpdate) and restores on cancel/refund — E2E-4 ✅; cancel restock fixed F50/F51, round 5
- ✅ Order detail stores `batch_id`; invoice prints batch no + expiry — E2E-4
- ⏳ UI Purchase entry lots appear once in batch add form
- ⚠️ Tax code / tax % on batch matches Tax Master / HSN — F20
- ❌ Batch discount % / scheme flows into Discount Master "Same as Batch" (`applied_on = batch`) — F23
- ⏳ UI Convert (non-batch ↔ batch) keeps stock correct
- ⏳ UI Inactive batch hidden from sale, still visible on old orders
- ⏳ UI Product delete → batches removed/handled (`ProductController` deletes `ProductBatch`)

### 8. HSN Master & Tax Master (`hsn_masters.index`, `tax_masters.index`)
- ⏳ UI HSN entered on product form auto-fills tax (`TaxMaster::lookupByHsn`)
- ❌ Tax Master `applied_on` (category / group / SKU / product / variant) — each target type resolves and applies — F20
- 🔧 Sale CGST+SGST (intra-state) vs IGST (inter-state) based on customer state vs company state — F22, round 4; ✅ E2E-3
- ✅ UT CGST / UTGST for union-territory customers — IGST to UT customers is correct for a Maharashtra seller (F22 correction)
- ⏳ UI Zero-rate kinds (exempt / nil / non-GST) → no tax on order (`zeroRateKind`)
- ⏳ UI Purchase tax used on purchase entry, sale tax on sales
- ⏳ UI Tax rows offered on customer registration / Account Master (`taxMasterRows`, international tax choice)
- ⏳ UI Inactive tax code not offered for new products; old products keep it
- ❌ Old "Vat & TAX" (`tax.index`, `product_taxes`) does not conflict with Tax Master on product create/edit — F20: the old product tax is what is charged (E2E-5)
- ✅ Invoice PDF tax breakup matches order totals (3-decimal rupee display) — E2E-1; ⚠️ F48 split not stored on the order

### 9. Discount Master (`discount_masters.index`)
For each `applied_on` type, check the discount applies in cart, checkout, admin Add Order and on the invoice:
- ❌ SKU product — F23
- ❌ Full variant — F23
- ❌ Same as Batch / Lot No. — F23
- ❌ Category (main) — F23
- ❌ Group — F23
- ❌ Customer (specific customer only) — F23
- ❌ Invoice (on invoice amount) — F23
- ❌ Role-wise (`role_key`): only that customer type gets it — F23
- ❌ Qty slab from/to boundaries — F23
- ❌ Scheme free qty, same/different scheme product (`scheme_product_stock_id`) — F23
- ✅ Discount code unique vs Coupon codes — F24
- ⏳ UI Audit trail entry on create/update/delete
- ✅ Deleted product / batch / customer → discount handled (no 500) — F24

### 10. Price Settings (`products.role_prices`)
- ❌ Role prices match Batch Master role prices — F19 / F25: two formulas, and Batch Master is not used
- ⏳ UI Product And Price List report (`product_detail_report`) shows same values

### 11. Warranty, Notes & Note Type Master
- ⏳ UI Warranty appears on product form + product detail page
- ⏳ UI Note (warranty_note_id) linked to product shows on storefront
- ✅ Note Type Master types appear in Add Note; unique names enforced — F29 (Note Type Master)
- ✅ Delete note type in use → blocked — F29

### 12. Size Chart / Measurement Points
- ❌ Size chart linked to category shows on product page — F31: test data on deleted categories; SQL to run
- 🔧 Measurement points appear inside size chart form — F31, round 3

### 13. Flash Deal & Coupon
- ✅ Flash deal product price on storefront, cart, order (`ProductFlashDealService`) — round 7 (F34): storefront and Add Order match
- 🔧 Coupon applies in web cart, API cart, admin Add Order; usage limit per user (`UserCoupon`) — F32, round 2; ⚠️ F33 no live coupon to test with
- ⚠️ Coupon + Discount Master together give the correct order total — F23 + F33

---

## B. Customer / Account masters

### 14. Account Master / Customers (`credits.index`, `customers.index`)
- ❌ Customer type (B2C / PTR / PTS / PTD / Govt / Export) → correct storefront price, discount and credit — F27
- ⏳ UI Business customer document request (`request-doc`) → approval changes customer type/access
- 🔧 GST no + GSTIN status → tax type at checkout — F35/F36, round 4 (new saves); run the report SQL
- ⚠️ Business & personal country/state/city use Location masters — F37
- ⏳ UI Territory (State master) and seller company dropdowns are filled
- ✅ Credit: limit, days, prepaid top-up, part repayments; credit payment at checkout (`payment_type = credit`) — E2E-2; ⚠️ partial credit needs a decision
- ⏳ UI Credit status/limit shown on admin profile matches customer credit page
- ✅ Customer actions locked down (no public customer sheets) — commit 84c228a

### 15. Transport & Booked To (`transports.index`, `booked-to.index`)
- ⚠️ Customer's default transport + booked-to (`user_details.transport_id`, `booked_to_id`) prefill on checkout and admin Add Order — F39: 66 mismatched pairs; SQL clears them
- ⏳ UI Booked To list filtered by selected transport (`CustomerController` 619–638)
- ⏳ UI Inactive transport/booked-to hidden for new picks, kept on existing customer/order
- ⏳ UI Order and invoice show booked-to branch card
- ⏳ UI Storefront shipping service partial lists active transports (`frontend/partials/cart/shipping_service`)

### 16. Local Delivery Partner, Sea Port, Airport
- ⏳ UI Each appears on checkout shipping service / admin Add Order for its delivery mode
- ✅ Inactive record kept on order edit (recent fixes for Sea Port / Airport) — Sea Port / Airport fixes
- ⏳ UI Country link on port/airport (import files `SeaPortsImport`, `AirportsImport`)
- ✅ No silent 191-char truncation on long names — Sea Port / Airport fixes

### 17. Location: Country / State / City / Zone (`countries`, `states`, `cities`, `zones`)
- ⏳ UI Address book (web + API) country → state → city cascade
- ⚠️ Customer business/personal location, Company Master, Contact, Lead all use the same lists — F37
- ⚠️ Zone ↔ Country ↔ Carrier price range → shipping cost at checkout — F42: shipping is flat rate, zones unused
- ⏳ UI Country change sets language + currency (country picker)
- ⏳ UI Deactivated country/state hidden at checkout

### 18. Carrier, Pickup Point, Shipping Config
- ⚠️ Carrier weight/price ranges × product weight (Dimension master) → shipping cost — F18 / F42
- ⚠️ Pickup point option on checkout; Pick-up Point Orders list — no pickup points exist locally
- ✅ Courier APIs (Delhivery / Bluedart / DHL) use customer address + package dimensions — F18: courier packages use the master

### 19. Series Master (`series.index`)
- ✅ Invoice/document type on Add Order picks the right series code (`DocumentType`, `document_type_field`) — E2E-4; server now checks the series is active (F43, round 7)
- ❌ Bill numbers run in sequence from–to; stop or warn at `to_bill_no` — F43: from/to range not enforced
- ⏳ UI Payment type on series matches order payment type
- ✅ Edit series (405 fix) works; inactive series not offered — round 6 edit page; inactive series not offered

### 20. Company Configuration (`company_configuration.edit`)
- 🔧 Our company state drives CGST/SGST vs IGST — F22/F45, round 4; table empty locally
- ✅ Logo / address / GST on invoice PDF — InvoiceRenderSmokeTest

### 21. Customer Package / Roles / Staff
- ✅ Classified packages limit customer product uploads — F46: no packages exist
- ⏳ UI Staff permissions hide master menus correctly

---

## C. CRM masters (customer-facing)

### 22. Contact Master / Classification (`contact-classifications.index`)
- ✅ Classifications in Add Contact; kind change blocked when in use — F47
- ⏳ UI Google contacts import maps country/state

### 23. Lead Department, Activity Type, Activity Sub Status
- ⏳ UI Show in Lead and Contact activity forms
- ✅ Delete blocked when used; inactive kept on edit — F47

---

## D. End-to-end scenarios (run after the per-master checks)
- ✅ **E2E-1 B2C web order:** new product (category, group, company, brand, HSN, batch, dimensions) → B2C customer → cart → coupon → checkout → invoice. Check price, tax, discount, shipping, batch and series number. — round 5
- ✅ **E2E-2 B2B (PTR) credit order:** PTR customer with GST, transport + booked-to → role price + role discount → credit payment → credit balance updated. — round 5; ⚠️ partial credit
- ✅ **E2E-3 Inter-state vs intra-state:** same cart for customers in our state and in another state → CGST+SGST vs IGST. — round 5
- ✅ **E2E-4 Admin Add Order:** same customers through admin Add Order → totals match the storefront. — round 5
- ❌ **E2E-5 Master changes after the order:** rename the company, change the tax rate, deactivate the batch or transport → old order and invoice don't change, and the edit screen still loads. — round 5: confirms F19 / F23 / F20
- ✅ **E2E-6 API (Flutter app):** product detail, cart, coupon, checkout totals match the web (`FlutterEcommerceAPI.postman_collection.json`). — round 5
- ✅ **E2E-7 Reports:** stock report, product & price list, in-house sale report match the batch quantities and orders above. — round 5
- 🔧 **E2E-8 Cancel / refund:** batch qty restored, credit reversed, coupon usage released. — round 5 F50/F51 fixed; coupon usage release not checked

---

## Notes / Findings

Round 1 (2026-11-27): masters 1–4, checked in code and against the local DB (MariaDB 10.4, `strict => false`). The UI checks (dropdowns and storefront screens) are still open because the admin wasn't signed in.

| # | Master | Check | Result | Note |
|---|--------|-------|--------|------|
| F1 | Category | Delete in use | ❌ | Not blocked. Products' `category_id` is set to null, but `product_categories` rows are left behind: **9 orphan rows** today (deleted category id 39), plus **8 rows pointing at deleted products**. Tax Master `applied_on_category`, Discount Master `category_id`, `company_category` and Category Based Discount are not checked. |
| F2 | Category | Unique slug | ❌ | Two categories share slug `surgicals` (101 under Veterinary, 120 under Human). `/category/surgicals` uses `->first()`, so category 120 can never be opened by URL. |
| F3 | Category | Validation | ❌ | `store`/`update` have no validation: name isn't required, no max length (column is varchar 50, and with non-strict mode longer names are **cut silently**), no check that the parent exists, no unique slug. `update` lowercases the slug but doesn't clean it like `store` does, so spaces and symbols can end up in URLs. |
| F4 | Category | Main category in pivot | ⚠️ | Product 276 (Towel Clamp Forceps) has main category 90, but there's no `product_categories` row for it. Filters that use the pivot will miss it. |
| F5 | Medical Group | Data | ⚠️ | The `groups` table is **empty** (0 groups, 0 `product_groups`, no tax or discount rows by group), so there's nothing live to sync. A test group has to be created in the UI. |
| F6 | Medical Group | Delete / validation | ❌ | Same code as Category: no validation, delete isn't blocked, and `product_groups`, Tax Master `applied_on_group` and Discount Master `group_id` are left orphaned. |
| F7 | Medical Group | MySQL 8 | ⚠️ | Raw SQL uses unquoted `groups` (`ProductController.php:435`, `DiscountMasterController.php:196`). Fine on MariaDB, but `GROUPS` is a reserved word in MySQL 8.0.2+, so sorting would throw a SQL error if the live server runs MySQL 8. |
| F8 | Company | Delete in use | ❌ | The guard checks products only on `marketed_by_id`. It skips products' `manufactured_by_ids` / `import_by_ids`. **44 companies** are used only as a product's manufacturer and can be deleted today. The storefront would then drop the manufacturer name without any warning. |
| F9 | Company | Orphans / stale names | ✅ | No orphan company ids on products, brands or batches, and no stale `marketed_by_name`. |
| F10 | Brand | Delete in use | ❌ | Not blocked. Products' `brand_id` is silently set to null (18 products have a brand). |
| F11 | Brand | Validation | ❌ | Only `company_id` is validated. Name isn't required, isn't unique and has no max length (varchar 50, cut silently). The slug isn't cleaned or checked for uniqueness on store/update. Bulk import doesn't skip duplicate names. |
| F12 | Brand | Data | ✅ | No orphan products, no duplicate names or slugs, and every brand has a translation. |
| F13 | Brand | Coverage | ⚠️ | Only 18 of 818 products have a brand. The brand filter and brand pages will look nearly empty. |

### Fix round 1 (2026-11-27): F1–F11
| # | Status | What changed |
|---|--------|--------------|
| F1, F6 | 🔧 fixed (code) | Category and Group delete is now blocked while in use, with a message listing the counts: products, product links, discount rows, tax master rows, companies, size charts and classified products for categories; products, product links, discount rows and tax master rows for groups. New `TaxMaster::countAppliedTo()`. |
| F1, F4 | 🔧 SQL to run | `sqlupdates/master_category_brand_cleanup.sql` removes orphan category/group links and adds the missing main-category links. Dry run on local, rolled back: 9 links removed, 1 added. |
| F2 | 🔧 SQL to run | The same SQL renames duplicate slugs (keeps the lowest id). Human > Surgicals moves to `/category/surgicals-120`. Code now rejects a slug another row already uses. |
| F3, F6, F11 | 🔧 fixed | Category, Group and Brand: name required, max 50 (server-side plus `maxlength` on the form), no duplicate name under the same parent (categories and groups) or anywhere (brands), parent must exist and can't be the row itself or its own child, slug cleaned the same way on add and edit, typed values kept when a save is rejected. Group/Category add with no parent no longer crashes. |
| F7 | 🔧 fixed | `groups` quoted in the two raw `ORDER BY` subqueries. |
| F8 | 🔧 fixed | Company delete guard now also checks products' `manufactured_by_ids` / `import_by_ids`. |
| F10 | 🔧 fixed | Brand delete is blocked while products or classified products use it (it no longer clears `brand_id`). |
| F11 | 🔧 fixed | Brand bulk import skips blank, over-long and duplicate names and lists what it skipped. |

Verified with `tests/Feature/ProductMasterGuardTest.php` (9 tests, all pass, run against the local DB in a rolled-back transaction). The full suite has 5 failures, but they also fail on the unchanged code: `ExampleTest`, `StockReportInlineEditTest` ×2, `TaxBatchMasterListingTest` batch ×2. **Still open:** click-through in the admin UI (needs sign-in) and running the SQL file.

### Round 2 (2026-11-27): masters 5–9, checked in code and the local DB
| # | Master | Check | Result | Note |
|---|--------|-------|--------|------|
| F14 | Attribute | Delete in use | ❌ | Deleting an attribute or an attribute value isn't blocked. Deleting an attribute leaves its values behind: **6 orphan values** today (deleted attributes 25 and 26, including garbled date values like `2027?03?15`). Product choices and variants would keep text for values that no longer exist. No product points at a deleted value today. |
| F15 | Attribute / Colors | Duplicates | ❌ | **25 duplicate values** within the same attribute (e.g. attribute 10 has `Ballpoint 2.50mm` twice as ids 285 and 287, and attribute 11 has `450gm` twice). Adding a value has no duplicate check. Colors has **4 duplicate hex codes** (MediumSlateBlue and LightSalmon are each listed twice, while Aqua/Cyan and Magenta/Fuchsia are true synonyms). |
| F16 | Attribute | Rename sync | ⚠️ | Renaming a value does update product choices, variant labels and carts, but only for stocks that have `id_variant`. **10 older stocks** with variant text and no `id_variant` are only logged and keep the old text. |
| F17 | Weight & Dimension | Coverage | ⚠️ | Only **98 of 2,476** variants have a dimension sheet. **1,410 variants** have no weight in either the master or the stock, so courier bookings fall back to a 0.21 kg default per piece. |
| F18 | Weight & Dimension | Shipping charge | ⚠️ | Courier packages (`ShipmentPackage`) use the master correctly. But the storefront carrier charge (`getShippingCost`) uses the old `products.weight` and ignores the master. This is dormant today because shipping is `flat_rate`, but it will give wrong charges if weight-based carrier shipping is turned on. 624 products have weight 0. |
| F19 | Batch / Lot | Sync with sales | ❌ **major** | Batch Master (`batch_masters`, 53 rows) is a separate list from the lots that are actually sold (`product_batches`, 2,446 rows). Cart, checkout, order placement and the invoice all read `product_batches` only, and Batch Master never writes back to it. The 53 rows cover just **3 SKUs**, and **52 of them have no matching sale lot** (e.g. SKU 4692 has 7 codes in Batch Master but the only live lot is `DMP-133`). Changing MRP, role prices, expiry, qty or status in Batch Master has no effect on the storefront, cart or orders. |
| F20 | HSN / Tax | Tax actually charged | ❌ **major** | Order tax comes from each product's old "Vat & TAX" row (`product_taxes`). Tax Master and HSN Master only decide whether a product counts as tax-free. **42 products** have a rate that differs from their HSN Master rate. Most are 0% on the product but 5% in HSN 3004 (DOTVITA-B12, CALF-DOT, DIGIDOT, MILKDOT, VEGDOT, D-BOOSTER, D-COOL, DOTCAL GEL…), and DOTLICK (HSN 2517) is the same. These may be undercharging GST, or be legitimately exempt; someone with the tax rules needs to confirm. |
| F21 | HSN / Tax | HSN coverage | ⚠️ | **152 products** have an HSN code that isn't in HSN Master, and 14,175 of 22,614 HSN rows have no rate. Only 6 Tax Master rows exist, including test rows `UAT-G12` (its code says 12, but it's set to 18%) and `UAT-EX`, plus two `G5` rows. **8 `product_taxes` rows** belong to deleted products. |
| F22 | HSN / Tax | CGST+SGST vs IGST | ❌ | The intra-state check is hard-coded to the customer state name "Maharashtra" (`OrderPlacementService::isMaharashtraCustomer`). It doesn't use Company Configuration, and that table is empty locally. UT CGST / UTGST from Tax Master is never used: union-territory customers get IGST. |
| F23 | Discount Master | Applied to orders | ❌ **major** | Discount Master isn't read by the cart, checkout, the API, admin Add Order or order placement. Its only use outside its own screens is a badge on the admin product list (and Batch Master reads). All 7 rows (product, batch, scheme and invoice discounts) have **no effect on any price or order total**. The discounts that do apply come from fields on the sale lots (`product_batches`). Role-wise and customer-wise discounts don't apply either. |
| F24 | Discount Master | Data | ✅ | No orphan product, stock, batch or customer references. Codes are unique and don't clash with coupons. |

### Round 3 (2026-11-27): masters 10–13, checked in code and the local DB
| # | Master | Check | Result | Note |
|---|--------|-------|--------|------|
| F25 | Price Settings | Two formulas | ❌ | The same role % settings (PTS 0, PTR 10, PTD 20, Govt 15, Export 20, B2C 10) are applied two different ways. **Add product** (`generateRoleBasedPrices`) adds each % to the base price on its own: PTR = base + 10%. **Stock report inline edit** (`generateRoleBasedPrices_excel`) chains them, each role on top of the previous one: PTS → PTR → PTD → Govt → Export. So a lot saved from the stock report gets very different role prices from one created with the product. |
| F26 | Price Settings | Recalculation | ⚠️ | Role prices are worked out once and stored. Changing a % in Price Settings doesn't update existing products or lots, and editing a product doesn't recalculate them either (the call is commented out in `ProductService.php:418`). |
| F27 | Account Master → price | Customer type | ❌ | The price shown is picked from `users.user_subtype` (pts/ptr/ptd/gov/expo, otherwise B2C). It doesn't use the Account Master **customer type** (`user_details.customer_type`), and the two disagree. User 1637 is a *Retailer* but is priced as PTS. User 3077 is an *Authorised Distributor* but priced as Export. User 3078 is a *Distributor* but priced as B2C. 2,596 customers have an empty subtype and 893 have NULL, so all of them get the B2C price. |
| F28 | Warranty | Delete in use | ❌ | Not blocked. The 1 product using the warranty would keep a `warranty_id` that points at nothing. |
| F29 | Notes | Delete in use | ❌ | Deleting a note isn't blocked when a product uses it as its warranty note (`warranty_note_id`). Note Type Master is ✅: unique slug, delete blocked while in use, and a rename carries over to its notes. |
| F30 | Notes | Security | ⚠️ | There is a note type `user_name_passwords` with 6 notes. Storing logins in plain admin notes means anyone with note access can read them. They should be moved to a password manager. (I did not open their contents.) |
| F31 | Size Chart / Measurement | Data / delete | ❌ | Both size charts ("test", "test medium") point at categories 1 and 2, which no longer exist, and their 2 detail rows point at deleted attribute values. That is test data to remove. Deleting a measurement point isn't blocked while a size chart uses it. (Category delete now checks size charts, from fix round 1.) |
| F32 | Coupon | App (API) | ❌ | In the Flutter API, `coupon-apply` / `coupon-remove` have **no auth**. They trust `user_id` from the request, so anyone can apply or remove a coupon on another user's cart. The API also date-checks welcome coupons, whose dates are 0, so in the app a welcome coupon always fails with "Coupon expired!". The web and admin paths treat welcome coupons correctly. |
| F33 | Coupon | Data | ⚠️ | All 5 coupons are expired or are 0-dated welcome coupons, so the coupon flow can't be tested until a test coupon is created. 1 `coupon_usages` row points at a deleted coupon. Product-based coupons point at existing products ✅. |
| F34 | Flash Deal | Data | ✅ | 1 deal, no orphan products, and it isn't left active past its end date. Whether the flash price reaches admin Add Order is still to check: `OrderPlacementService` never reads flash deals. |

### Round 4 (2026-11-27): masters 14–23, checked in code and the local DB
| # | Master | Check | Result | Note |
|---|--------|-------|--------|------|
| F35 | Account Master | GST state vs tax split | ❌ | The GSTIN's first two digits give the customer's real state. **32 customers** have business state Maharashtra but a non-27 GSTIN, so they get CGST+SGST when the invoice should be IGST. **5 customers** have a Maharashtra (27) GSTIN but another business state, so they get IGST when it should be CGST+SGST. **2 more** have an MH GSTIN and no business state, and **4** have a GSTIN with no business state at all. Nothing checks the GSTIN against the state on save. |
| F36 | Account Master | GSTIN format | ❌ | **131 of 1,349** GST numbers don't match the 15-character GSTIN pattern. |
| F37 | Account Master | Location consistency | ⚠️ | Customer locations don't always match: **4 addresses** have a city outside the chosen state, **5 customers** have a business city outside the business state, and **1** has a business state outside the business country. **3 customers** have no `user_details` row, and **4 addresses** belong to deleted users. |
| F38 | Transport | Delete in use | ❌ | Transport delete is blocked only when Booked To rows exist. It doesn't check customers or orders. **68 customers** have a default transport that no longer exists (about 50 different deleted ids), and **1 order** does too. |
| F39 | Booked To | Delete / match | ❌ | Booked To delete has **no guard at all**. **36 customers** point at a deleted Booked To, and **66 customers** have a Booked To that belongs to a different transport than their own. Checkout and Add Order prefill those mismatched pairs. |
| F40 | Local Delivery Partner | Delete in use | ❌ | Not blocked. Orders point at partners by id (no orphans today). Sea Port and Airport are ✅: guarded since the recent commits. |
| F41 | State / City | Delete in use | ❌ | State and city delete are hard deletes with no guard. The tables have a `deleted_at` column, but the models don't use soft deletes. Addresses, customers, companies, leads, contacts and cities all point at them. Deleting **Maharashtra** (id 22) would switch every MH customer to IGST. Country has no delete, which is fine. Zone delete resets its countries to zone 0 without warning. |
| F42 | Carrier / Shipping | Data | ⚠️ | 2 carriers and 3 zones, but shipping is `flat_rate`, so none of it is in use. Carrier delete also deletes its price ranges with no warning. |
| F43 | Series Master | Bill range | ❌ | `from_bill_no` / `to_bill_no` / `total_bills` are never read when numbering an order. The range isn't enforced, and all 13 series have it blank anyway. Admin Add Order only lists active series, but the server accepts any series code it's sent and doesn't check it's an active one. |
| F44 | Series / Orders | Test data | ⚠️ | The orders table has test orders `UITEST-1001`…`1004` (16 orders in total). |
| F45 | Company Configuration | Data | ❌ | The `company_configurations` table is **empty** locally. Our own state is assumed to be Maharashtra in code (see F22), so this page has no effect on the tax split. |
| F46 | Customer Packages / Roles | Data | ✅ | No classified packages exist (0 rows, no users linked). Every staff member has a valid role. |
| F47 | Contact Master / Lead masters | Data / guards | ✅ | No orphans across 530 contacts, 2,526 leads and 4,203 lead activities. Activity Type and Sub Status delete check both leads and contacts, Classification checks children and contacts, and Department checks leads. One small gap: Department doesn't check contacts, but no contact has a department today. |

### Fix round 2 (2026-11-27), branch `sabir/master-sync-guards`
| # | Status | What changed |
|---|--------|--------------|
| F32 | 🔧 fixed | App API `coupon-apply` / `coupon-remove`: a `user_id` in the body must now match the logged-in token, otherwise the call returns 401. Guests can only act on their own `temp_user_id`. (The `System-Key` header is shared by every copy of the app, so it never identified the user.) Welcome coupons now work like on the web: the user must have one assigned, and it expires on that user's own date instead of always failing with "Coupon expired!". |
| F38 | 🔧 fixed | Transport delete also checks customers' default transport and orders, not only Booked To. |
| F39 | 🔧 fixed + SQL | Booked To delete is blocked while customers or orders use it. `sqlupdates/customer_transport_cleanup.sql` clears the defaults that point at deleted or mismatched transports and branches. Dry run on local, rolled back: 36 + 68 + 1 rows. |
| F40 | 🔧 fixed | Local Delivery Partner delete is blocked while orders use it. |
| F41 | 🔧 fixed | State delete is blocked while cities, addresses, customers, companies, company configuration, leads or contacts use it. City delete is blocked while addresses, customers, companies, company configuration or leads use it. |

Verified with `tests/Feature/LogisticsMasterGuardTest.php` (7 tests, all pass). Full suite: 126 tests; only the same 5 failures that also fail without these changes.

### Fix round 3 (2026-11-27), branch `sabir/master-sync-attribute-guards`
| # | Status | What changed |
|---|--------|--------------|
| F14 | 🔧 fixed + SQL | Attribute delete is blocked while products use it (its options or attribute list) or a size chart uses one of its values. An unused attribute is now deleted together with its values and category filter links, instead of leaving them behind. Value delete is blocked while a product's options, a variant or a size chart uses it. `sqlupdates/attribute_sizechart_cleanup.sql` removes the 6 orphan values. |
| F15 | 🔧 fixed (new data) | Attribute names must be unique. A value can't be added twice to the same attribute, ignoring case and spaces. A value can't be moved to another attribute when edited, because products store values per attribute. The 25 existing duplicate pairs are **not** merged, since variants point at one id or the other. The SQL file has a query to list them. Color delete is blocked while a product or variant uses the color. Color codes were already unique for new entries. |
| F28 | 🔧 fixed | Warranty delete is blocked while products use it. |
| F29 | 🔧 fixed | Note delete is blocked while a product uses it as its warranty note. |
| F31 | 🔧 fixed + SQL | Measurement point delete is blocked while a size chart uses it. The SQL file deletes the 2 test size charts on deleted categories, plus any size chart rows pointing at deleted charts, points or values. Dry run on local, rolled back: 6 + 0 + 2 + 2 + 0 rows. |

Verified with `tests/Feature/AttributeMasterGuardTest.php` (6 tests, all pass). Full suite: 132 tests; only the same 5 failures that also fail without these changes.

### Fix round 4 (2026-11-27), branch `sabir/master-sync-gst-split`
| # | Status | What changed |
|---|--------|--------------|
| F22 | 🔧 fixed | Our own state is no longer hard-coded as "Maharashtra" in order totals (`OrderPlacementService`) or the invoice (`invoice2`). New `App\Support\GstState::sellerStateName()` takes it from the billing company picked on Add Order (for the invoice, from the order code's company prefix). If there isn't one, it uses Company Configuration, then the DOTCOM PHARMA company, then Maharashtra. Storefront orders and today's DP orders split exactly as before. An order billed from a company in another state now splits correctly. State names are compared through GST codes and aliases, so Pondicherry = Puducherry. **Correction to F22:** for a Maharashtra seller, IGST to union-territory customers is *correct*. UTGST only applies when the seller is itself in a UT, so that part was not a bug. |
| F35 | 🔧 fixed (new saves) + report | Admin business customer create, admin customer edit and storefront business registration now check the GSTIN: 15-character shape, a real state code, a correct check character, and a state code that matches the business state. On edit it's only re-checked when the GSTIN or business state changes, so old bad data doesn't block unrelated edits. **Corrected counts:** `sqlupdates/report_gstin_state_mismatch.sql` (read-only) finds **15 customers** whose real GSTIN state differs from their business state, **128** whose "GST number" isn't a GSTIN, and **3** with a GSTIN but no business state. Of the 128, 50 are just `29`, 72 are `B2CS` and 4 are `B2C`, all apparently placeholders for unregistered buyers, and they print on invoices as if they were GST numbers. My earlier count of "32 in Maharashtra with a non-27 GSTIN" was mostly those placeholders. |
| F36 | 🔧 fixed (new saves) | Covered by the GSTIN check above. The checksum agrees with 344 of 353 well-formed local GSTINs; the other 9 have a wrong check character (likely typos). |
| F45 | 🔧 partly | Company Configuration's state is now used when no billing company is given. The table is still empty locally, so filling it in (or leaving the DOTCOM PHARMA company's state correct) is what drives the split. |

New findings while fixing:
| # | Master | Check | Result | Note |
|---|--------|-------|--------|------|
| F48 | Invoice | Tax split stored? | ⚠️ | The CGST/SGST/IGST split isn't stored on the order. The invoice works it out again every time it's printed, from the customer's *current* state. If a customer's state is corrected later, invoices that were already issued would print a different split. That is risky for a tax document, so it's worth storing the split on the order. |
| F49 | State master | Data | ⚠️ | Under India, the states list includes non-states: Kenmore, Narora, Natwar, Paschim Medinipur and Vaishali (city or district names). Ladakh is missing. |

Verified with `tests/Feature/GstStateSplitTest.php` (4 tests) and `tests/Feature/InvoiceRenderSmokeTest.php` (the invoice PDF still renders; it runs in its own process because PDF rendering leaves global state behind). The tests caught one real bug before commit: PHP turns the key `'27'` into the integer 27, which would have rejected every valid GSTIN. Full suite: 137 tests; only the same 5 failures that also fail without these changes.

### Round 5 (2026-11-30): end-to-end order scenarios, on branch `sabir/master-sync-gst-split`
Run against the local DB through the real order code (`OrderPlacementService`, the storefront price helpers and the app API), each inside a transaction that is rolled back. Real orders were placed and then undone, so nothing was kept. Product used: Shearing Clipping Scissor (#142), lot "Basic" (#8), 5% product tax, MRP ₹1,050. Admin screens were not clicked through: the browser pane was hidden and refused the page.

| Scenario | Result | What happened |
|---|---|---|
| E2E-1 B2C order | ✅ | A B2C customer (MH) gets the B2C role price ₹508.20 less the lot's 2% discount, giving ₹498.04 + 5%. The storefront shows ₹522.94 incl. tax, the same figure as Add Order. Qty 2 comes to ₹1,045.88, split CGST ₹24.90 + SGST ₹24.90. |
| E2E-2 PTR credit order | ✅ / ⚠️ | A PTR customer gets ₹385 → ₹377.30 + 5%, ₹792.33 for 2. Paying on credit takes ₹792.33 off the ₹25,000 limit, and a cancel gives it all back. ⚠️ With an order above the limit (PTS customer, ₹1,000 limit, order ₹1,080.45), the order still goes through: ₹1,000 comes from credit and **₹80.45 is left unpaid**, with no warning at order time. Please confirm that's intended (partial credit). |
| E2E-3 In-state vs out-of-state | ✅ | Same cart for a B2C customer in Gujarat: same price, IGST ₹49.80 instead of CGST+SGST. The new GST split works end to end. |
| E2E-4 Add Order matches storefront | ✅ | A placed admin order (`DP-O-26-27-11`, rolled back) has the same grand total as the Add Order summary (₹792.33), the order line keeps batch #8, and the lot qty goes 10 → 8. PTS customer: ₹350 → ₹360.15 incl. tax, matching between the two. |
| E2E-5 Master edits after pricing | ❌ confirms F19 / F23 / F20 | Setting Batch Master MRP and role price to ₹1 and adding a 50% Discount Master row for the SKU: **no change at all** to the order total (₹792.33). Changing the old product tax from 5% to 12% does change it (to ₹845.15). So it's the old product tax that's charged, not Tax/HSN Master. |
| E2E-6 App API price | ✅ | `api/v2/products/{slug}/{user}` returns ₹396.17 for a PTR login and ₹522.94 for a guest, the same as the website. |
| E2E-7 Reports / stock | ✅ | After order and cancel, the lot qty and the variant stock qty stay equal. |
| E2E-8 Cancel | ✅ / ❌ | A plain cancel returns stock (7 → 10) and releases credit ✅. See F50 and F51 for two cancel bugs. |

New findings:
| # | Area | Result | Note |
|---|---|---|---|
| F50 | Cancel / restock | ❌ | `product_restock()` finds the stock by its **variant text** (`order_details.variation`), not by id. After a variant label changes (an attribute value rename updates `product_stocks.variant` but not old order lines), cancelling the order **returns nothing to stock**. In the test, 3 units were lost. Order lines don't store the stock id at all. |
| F51 | Cancel / restock | ❌ | Cancelling an order that was already **delivered** still puts the goods back in stock (4 → 7 in the test). `OrderDeliveryStatusService::change()` overwrites the line status with "cancelled" before `product_restock()` checks for "delivered", so the check never fires. |
| F52 | Low-stock alert | ⚠️ minor | `DbNotification` writes `Auth::user()->id` into `notifiable_type`, so an order that drops stock below the alert level **crashes when no web user is logged in** (seen in a script; storefront, admin and API checkout are fine). It also stores a user id in a column meant for a class name. |

### Fix round 5 (2026-11-30), branch `sabir/master-sync-cancel-restock`
| # | Status | What changed |
|---|--------|--------------|
| F50 | 🔧 fixed | `product_restock()` now finds the stock row through the line's batch (`batch → product_stock_id`) first, then the variant text, then the product's only stock row. If none of those match, it writes a warning to the log instead of silently returning nothing. A cancel after a variant rename now returns the stock. |
| F51 | 🔧 fixed | All six cancel paths now pass the line's status from *before* the change: admin status change, seller status change, `OrderService`, customer web cancel, app API cancel, and order delete. Lines that were already **delivered** or already **cancelled** are not restocked, so a delivered order isn't put back and cancelling twice no longer restocks twice. That second one was a further bug the tests found: double cancel took the lot from 10 to 13. |

Verified with `tests/Feature/OrderCancelRestockTest.php`. It places real admin orders and cancels them through `OrderDeliveryStatusService`, inside a rolled-back transaction, with mail and notifications faked and the delivery SMS template turned off for the test. All 3 tests **fail on the old code** (double cancel 13 instead of 10, rename lost 3 units, delivered order restocked) and pass with the fix. Full suite: 140 tests; only the same 5 failures that also fail without these changes.

### Round 6 (2026-11-30): every master page and the storefront, opened through the app
The browser pane was hidden, so instead of clicking by hand every page was requested through the real app (HTTP kernel) as a logged-in admin, inside a rolled-back transaction. This runs the routes, permissions, controllers and views, but not JavaScript or layout.

| Area | Result | Note |
|---|---|---|
| Admin master pages (list / add / edit / show, 42 masters, 148 addresses) | ✅ 128 open cleanly | 3 list pages redirect to add the default `country_id=101` filter (airports, countries, sea ports), which is expected. 9 edit/show pages were skipped because there's no record to open: no Medical Groups, customer packages or pickup points exist locally. |
| Same, errors | ⚠️ 8, none reachable from a button | See F53. |
| Storefront (home, all categories, all brands with products, 40 product pages, search, category filter, cart, flash deals) | ✅ 402 of 402 | 134 pages each for a guest, a B2C customer and a PTR customer, all opened fine. |

| # | Area | Result | Note |
|---|---|---|---|
| F53 | Leftover routes | ⚠️ minor | `Route::resource()` registers pages whose controllers have no method behind them: `show` for carriers, cities, transports, zones and local delivery partners, and `create`/`edit` for measurement points (that screen uses a pop-up instead). Typing one of those addresses gives a 500 error instead of a 404. No button links to them. The fix is `->except([...])` on those routes. |

### Fix round 6 (2026-12-01, round 7 overall), branch `sabir/master-sync-round7`
Built on `sabir/master-sync-fixes`, which merges fix rounds 2–5.

| # | Status | What changed |
|---|--------|--------------|
| F52 | 🔧 fixed | The low-stock alert (and every other `DbNotification`) no longer reads the logged-in user, so placing an order with no web login (a script, a queue, a scheduled job) no longer crashes. Laravel was already overwriting that column with the right class name, so existing rows are fine (all 118 local rows say `App\Models\User`). |
| F53 | 🔧 fixed | Removed the resource routes that had no method behind them: `show` for carriers, cities, transports, zones and local delivery partners, and `create`/`edit` for measurement points. Those addresses now give 404/405 instead of a 500. Every route a screen links to is still there. |
| F43 | 🔧 partly | Add Order now rejects an order series that isn't an active code in Series Master (compared after clean-up, so `E-INV` matches `EINV`). Before, the server accepted any 1–5 letter code. The from/to bill range is still not enforced: all 13 series have it blank, so it needs a decision on what should happen at the end of a range. |
| F34 | ✅ checked | Flash deal price reaches the cart and Add Order: product 113 (2% flash deal) quotes ₹398.43 on both the storefront and Add Order, and ₹406.56 on both with the deal removed. Run against the local DB and rolled back. |
| F41 (zone) | 🔧 fixed | Zone delete is blocked while countries or carrier prices use it, instead of quietly moving its countries to "no zone". |
| F42 | 🔧 fixed | Carrier delete is blocked while orders or carts use it. An unused carrier still takes its own weight/price ranges with it. |
| F47 | ✅ no gap | Department → contacts: the `contacts` table has no department column, so there's nothing to check. |

Verified with `tests/Feature/MasterSyncRound7Test.php` (5 tests). All 5 fail on the old code and pass with the fix. Full suite: 145 tests; only the same 5 failures that also fail without these changes.

### Still open after round 7
**Need a decision from the business before any code change:**
| # | Question |
|---|---|
| F19 | Batch Master vs the lots that are sold (`product_batches`). Should Batch Master become the screen that edits the sold lots, or should it be retired? Today changing it has no effect on prices or stock. |
| F23 | Discount Master isn't applied anywhere. Should it apply in the cart, checkout, app and Add Order, and if so, how does it combine with the lot discount and coupons? |
| F20 / F21 | 42 products are charged a different GST rate from their HSN Master rate. Which one is right? Should Tax/HSN Master become the rate that's charged? |
| F25 / F26 | Role prices: add each % to the base (Add Product) or chain them (stock report)? Should a Price Settings change recalculate existing lots? |
| F27 | Should the storefront price follow the Account Master customer type instead of `user_subtype`? If so, what's the mapping (Retailer → PTR? Distributor → PTD? Authorised Distributor → ?). |
| F43 | What should happen when a series reaches its `to_bill_no`: block, warn, or roll to a new series? |
| F48 | Store the CGST/SGST/IGST split on the order at the time it's placed (needs new columns, so a `sqlupdates` file), so issued invoices never change? |
| E2E-2 | An order above the credit limit goes through with the extra left unpaid. Intended? |

**Data to clean or run by hand:** the round 1–3 SQL files (`master_category_brand_cleanup.sql`, `customer_transport_cleanup.sql`, `attribute_sizechart_cleanup.sql`) and the read-only report `report_gstin_state_mismatch.sql`. Also: the 25 duplicate attribute-value pairs (F15), test orders `UITEST-1001`…`1004` (F44), test tax rows `UAT-G12`/`UAT-EX` (F21), bad state rows and missing Ladakh (F49), the 15 GSTIN/state mismatches and 128 placeholder GST numbers (F35), and moving the logins out of the `user_name_passwords` notes (F30).

**Lower-priority code gaps:** F16 (10 old stocks with no `id_variant` keep old text on rename), F18 (storefront carrier charge should use the Dimension master weight; dormant while shipping is flat rate), F17 (most variants have no weight).

**⏳ UI boxes (47):** need a click-through in the admin and storefront by someone signed in. The round 6 HTTP run shows those pages open without errors, but it can't confirm dropdown contents or JavaScript.

### Fix round 7 (2026-12-01), branch `sabir/cart-3-decimals`: storefront vs Add Order
Placed the same order through both pipelines over their real routes: SULPHADOT 100ml, lot #120, 5% GST, quantity 6. Customers: B2C in Maharashtra, PTR in Maharashtra, B2C in Gujarat. Add Order was posted as a Sales Invoice. Rolled back.

| # | Area | Result | Note |
|---|---|---|---|
| F54 | Storefront vs Add Order | ❌ → 🔧 | Customer, price tier, MRP, discount, lot, stock taken, shipping and payment all matched. Money did not: the storefront was a few paise higher (B2C ₹794.640 vs ₹794.594; PTR tax ₹28.68 vs ₹28.665). The `carts` table stored price and tax at 2 decimals, so the website order used a rounded unit price (₹126.13 instead of ₹126.126) and a rounded per-unit tax multiplied by qty. Add Order works them out at 3 and 6 decimals. **Fix:** `sqlupdates/cart_three_decimals.sql` widens `carts` price columns to 3 decimals and `tax` to 6, and the "added to cart" pop-up now totals the same way as the order. With the SQL applied, both give the same figures to the paisa at qty 6 and qty 97 (₹12,845.933). |
| F55 | Order fields | ⚠️ minor | Only Add Order records `document_type`, `fod_mode`, transport surface mode and delivery terms; storefront orders leave them blank. `free_shipping` is 0 on the storefront and 1 on Add Order, though both charge ₹0. |
| — | Stock | ✅ | Sales Invoice takes stock exactly like the storefront. Order Entry and Performa Invoice don't take stock, by design (`DocumentType::stockEffect`). |

Verified with `tests/Feature/CheckoutAddOrderParityTest.php`. It skips until the SQL is applied, and passes on a copy of the local DB with the SQL applied. Full suite on both: 146 tests; only the same 5 failures that also fail without these changes.

### Mobile round (2026-12-02), branch `sabir/mobile-responsive`
Every screen opened at a 375px phone width (Playwright, signed in where needed) and checked for anything wider than the screen: 30 guest storefront pages, 52 signed-in customer pages, 211 admin pages (list, add, edit and show pages reachable from the menus). The Google Translate widget, which sits off-screen on purpose, is ignored.

| # | Area | Result | Note |
|---|---|---|---|
| M1 | Storefront and customer account | ✅ / 🔧 | All fit except Coupons: the coupon card's notch circles stuck out 9px. Clipped at the card edge. |
| M2 | Admin lists | 🔧 | Products › All, Cities and Product Enquiry tables were wider than the phone. Secondary columns now fold into the row's + expander below `md`. HSN Master pagination now wraps (`public/assets/css/admin-mobile.css`). |
| M3 | Batch / Lot Master › Add | 🔧 | The 7-column header grid stacks into labelled fields on phones. |
| M4 | Customer order details, Admin order view, Product Enquiry | 🔧 | 500 errors: orders with no shipping address (test orders `UITEST-100x`) and an enquiry for a deleted product. Now null-safe. |
| M5 | Checkout delivery step | 🔧 | When a courier can't quote (no account set up, API down), the step now says so straight away instead of failing at Complete Order. Local env has no courier credentials (`SHIPWAY_*`, `BLUEDART_*`, `DHL_*`, `DELHIVERY_API_TOKEN` empty), so locally use Local or Transport delivery. |
| M6 | Product page total | ❌ → 🔧 | Showed ₹794.640 for 6 × SULPHADOT while the cart and order charge ₹794.594. Same 3/6-decimal rule as the cart now. |
| M7 | Add to cart before the page picks a lot | ❌ → 🔧 | A quick tap sent no `batch_id`, the cart line had no lot, and at checkout it took product stock without taking it from any lot (stock 2207 drifted to 894 vs lot 900). The server now picks the cheapest in-stock lot, like the page. `tests/Feature/AddToCartPicksLotTest.php` fails on the old code. |

Still dead (no menu link, vendor addons not installed): `/admin/orders` (no index), Financial Archives, Email Templates, Club Points, Manual/Offline payment pages, `/earning-points`. Some public GET routes run data jobs when opened (`/set-category`, `/insert_product_variant_forcefully`, `/convert_*`, `/send-cart-reminder-emails`, `/create-storage-link`, `/clear-session`, `/test-otp`); they should be removed or put behind admin auth before go-live.

Verified: full suite 147 tests, only the same 5 failures as before.

### Test suite clean-up (2026-12-02), branch `sabir/test-suite-fixes`
The 5 tests that had failed since round 1 now pass: full suite 147 tests, 0 failures (1 skipped: no size chart uses a measurement point in the local data).
- `ExampleTest`: `getBaseURL()` read `$_SERVER['HTTP_HOST']`, which tests, console and queue runs don't have. Falls back to the request host.
- `StockReportInlineEditTest` (customer gets 404): the 404 page crashed on `get_system_currency()->symbol`. Cause: `get_setting()` kept settings in a PHP `static`, so a fake settings list planted by `OrderFormHelpersTest` leaked into every later test. Settings now live on the app instance, and `get_system_currency()` never returns null (default, then INR, then any currency).
- `StockReportInlineEditTest` (column order) and `TaxBatchMasterListingTest` ×2: tests were out of date. Headings go through `translate()` ("SR.No" shows as "Sr.No"), and the tab is now "Batch Adjustment".
