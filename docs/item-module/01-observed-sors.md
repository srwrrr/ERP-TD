# Item module: what Sors ERP does today (observed)

Observed on 2026-11-20 by clicking through the live Sors ERP (erp.techdiversitybd.com) with an existing
account, read-only. Nothing was created, edited or saved. No source code was available. Counts are what
the screens showed on that day; product names are left out on purpose (the rebuild uses synthetic data).

## 1. Screens (sidebar order)

| Screen | Route | What it holds |
|---|---|---|
| Category | `/modules/item/category` | Tree: 3 parent categories, 124 subcategories. Position, status, account mapping, import/export |
| Items | `/modules/item/items` | 2,194 items. Search, filters (type, category, brand, status, more), export/import, barcode import/export/generate, templates, drafts, item groups |
| Brand | `/modules/item/brand` | 121 brands: name, description, status, created date |
| Attribute Sets | `/modules/item/attribute-sets` | 14 sets (Audio, Battery, Color, DPI, ...): code, required flag, attribute count, status |
| Specification Templates | `/modules/item/specification-templates` | 6 templates (gamepad, headphone, keyboard, monitor, mouse, mousepad), 9 to 18 rows each |
| Shipping Templates | `/modules/item/shipping-templates` | Shipping & returns text blocks; tabs "Methods" and "Checkout rules" |
| Q&A Templates | `/modules/item/faq-templates` | Buyer questions copied onto an item's Q&A panel |
| Promotions | `/modules/item/promotions` | Fixed / percentage discounts with conditions (min qty), validity period, usage limit |
| Packages | `/modules/item/packages` | Bundles of items with own SKU, price, discount |
| Units | `/modules/item/units` | 9 units: code, plural, base unit, multiplier |
| Barcode Templates / Generator | `/modules/item/barcode-*` | Label layouts and printing |
| AI Item Builder | `/modules/item/ai-item-builder` | House style per category: naming format, example names, spec template, word counts for short/long description, number of key features and buyer questions |
| Price Watch | `/modules/item/price-watch` | Watches competitor pages and flags when a competitor is cheaper |
| User Guide | `/modules/item/user-guide` | Static help page |

## 2. Item record (Create Item form, 3 steps)

**Step 1, Basic item information (ERP data)**
- Basic: name*, SKU* (generator, format `TD-BRAND-MODEL-COLOR-VARIANT`), barcode (generator), brand*, type*, status*, HSN code
- Behaviour flags: purchasable, saleable, track inventory, returnable, serialized, non-stockable, bundle/kit
- Classification: categories* (multi), unit*, warranty days*, tags (with "hide on storefront" toggle)
- Inventory & logistics: low-stock threshold, inventory account, weight (kg), dimensions L×W×H (cm)
- Pricing: purchase account, COGS account, selling price*, regular/MSRP price, selling VAT %, sales account
- Variants: attribute sets → generated combinations
- Sales schedule: time-limited sale price that switches back automatically
- Channels: POS, eCommerce, backend, deliverable

**Step 2, eCommerce information** (frontend data): reached only after step 1 validates; seen on the item
view page instead: slug, images, specifications, YouTube reviews, shipping & returns, drivers, related products,
reviews, SEO meta title.

**Step 3, Review & save.** Drafts are supported ("Drafts (8)"); a completeness bar shows "% complete".

Item view page tabs: Overview, Variants, Specifications, YouTube Reviews, Shipping & Returns, Drivers,
Related Products, Reviews, History (change log). Header shows stock vs minimum, selling/regular/purchase price,
VAT, image count, flags (incl. EMI available), valuation method (average cost), accounting accounts.

## 3. Weaknesses seen (candidates for the report's "W" list)

Data quality (what CQARS-style checks would catch):
- **IQ-1** Every item on the first list page shows "No key points — add a specification sheet". Only 6
  specification templates exist for 124 subcategories.
- **IQ-2** Items are active and published to POS + eCommerce with price ৳0.00; a package is active at ৳0.00.
- **IQ-3** An item had selling price **above** its regular/MSRP price (sale price higher than "regular").
- **IQ-4** Published items with 0 images, 0 kg weight and 0×0×0 cm dimensions (shipping cost cannot be computed).
- **IQ-5** Duplicate-looking items (same product name with and without "version 2", one active, one inactive).
- **IQ-6** Units overlap: "Pcs", "Piece" and "Unit" all exist with multiplier 1.
- **IQ-7** Category tree mixes brands into categories ("<Brand> PC Components" subcategories) while Brand is
  also a separate field.
- **IQ-8** Test data in production: shipping templates named "QA Ship Tpl ... EDITED", "test"; a Q&A template
  whose description is "1".
- **IQ-9** The AI Item Builder defines a house style (name 50–60 characters, word counts, number of key
  features) but nothing checks existing items against it.

Correctness / consistency:
- **IC-1** Out-of-stock count disagrees between screens: dashboard 1,388, Items page 121.
- **IC-2** Brands page: total 121 but "Active 15, Inactive 0".
- **IC-3** Several pages have the browser title "Laravel" (framework default).
- **IC-4** User Guide describes Colors, Sizes and Manufacturers screens that are not in the menu and omits
  8 screens that are.

Process:
- **IP-1** No review step: an item goes straight from save to the website; nobody checks content before
  publication (no maker-checker).
- **IP-2** Completeness ("43% complete") is shown while typing but not stored, reported or enforced.

More, from the item History tab and ACL list:
- **IP-3** Item History logs field-level changes (who, when, old → new) but no reason. One item's selling price
  changed three times in about six minutes with no approval or comment; price changes are not gated.
- **IP-4** An item was created at price 0 and priced afterwards, so a ৳0 item exists (and can be published)
  in between.
- **IQ-10** Specification templates are not applied automatically: a monitor has no specifications although a
  Monitor template exists.
- **IQ-11** Test roles ("ZZTACL… Viewer, read-only item role for testing") remain in the live role list
  (same pattern as IQ-8).
- **IQ-12** (seen 5 Dec) The Color attribute set holds 539 values, including non-colours such as "Box Brown" and
  "Box Red", so a variant's "colour" can be a packaging name. The number of attribute sets grew from 14 (20 Nov)
  to 127 (5 Dec). Variants in Sors are built from attribute sets: an RK61 keyboard uses Color, Hot Swap Option
  and Switch Option (12 possible combinations), keeps 4 of them, each with a SKU suffix and a price adjustment,
  and marks one as the default.
- **IA-1** Several custom roles hold ~1,470 permissions each (near everything), so most staff can edit the
  catalogue; ties to the over-privilege weakness W2.

## 4. Still to observe
- Category / brand edit forms in detail, item import file format.
- Per-role Item permissions (role detail did not open from the list; use the "…" menu next time).
- How "View on Frontend" maps to the website (Frontend Control module).
