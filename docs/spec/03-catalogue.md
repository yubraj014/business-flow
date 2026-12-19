# Spec 03 — Catalogue: categories, products, variants, images and tags

> **Prefix:** `CAT` · **Status:** Draft · **Related:** ADR-001 (everything lives in the business's own database), ADR-002 (permissions, not roles), tables `categories`, `products`, `product_options`, `product_option_values`, `product_variants`, `product_variant_option_value`, `product_images`, `tags`, `product_tag`

The catalogue is what the business sells. A **product** is what customers recognise ("Classic T-shirt"). A **variant** is what is actually sold, priced and counted ("Classic T-shirt / Red / M"). Every rule here applies inside one business (TEN rules already guarantee that).

Out of scope here, covered by their own specs:
- Promotional, discount and scheduled prices: **04-pricing (PRC)**. This spec only covers a variant's *regular* price.
- Changing stock levels: **07-stock (STK)**. The catalogue shows stock but never changes it.

**Terms**
- *Till*: the sales screen, where staff search for products to sell.
- *Sellable*: an active variant of an active, non-deleted product.

---

## A. Categories

**CAT-01 — Categories have unique slugs and at most one level of nesting.**
*Why:* `categories.slug` is unique where `deleted_at IS NULL`; one level (Clothing → T-shirts) keeps the till menu simple.
- Given a category "T-shirts", when another category named "T-Shirts" is created, then it is refused (the slug `t-shirts` is taken).
- Given category "T-shirts" was deleted, when a new "T-shirts" is created, then it is allowed.
- Given "Clothing" → "T-shirts", when a category is created under "T-shirts", then it is refused (only one level).
- Given a category, when it is made its own parent, then it is refused.

**CAT-02 — A category that is still in use can't be deleted.**
*Why:* `products.category_id` and `categories.parent_id` are `RESTRICT`.
- Given a category with products or sub-categories, when it is deleted, then it is refused with "category is still in use".
- Given an empty category, when it is deleted, then it is soft-deleted.

---

## B. Products and variants

**CAT-03 — Every product has at least one variant.**
*Why:* prices, SKUs and stock live on variants, so a product without one can't be sold.
- Given a product created with no options, then a single variant named "Default" is created with the given SKU and price, and marked as the default.
- Given a product with one variant, when that variant is deleted, then it is refused ("a product needs at least one variant").

**CAT-04 — Exactly one variant per product is the default.**
*Why:* partial unique index `(product_id) WHERE is_default`; lists and the till show the default first.
- Given a product with variants S, M and L where M is the default, when L is made the default, then L is the default and M no longer is, in one step.
- Given the default variant is deleted, then the next active variant (by sort order) becomes the default.

**CAT-05 — SKUs and barcodes are unique among non-deleted variants, ignoring case and surrounding spaces.**
*Why:* staff scan or type them at the till; a duplicate would sell the wrong item.
- Given a variant with SKU `TS-RED-M`, when another variant is saved with SKU ` ts-red-m `, then it is refused.
- Given a deleted variant with SKU `TS-RED-M`, when a new variant uses `TS-RED-M`, then it is allowed.
- Given two variants with no barcode, then both are allowed (barcode is optional).

**CAT-06 — Options define variants: each variant has exactly one value for each of its product's options, and no two variants share the same combination.**
*Why:* `product_variant_option_value`; "Red / M" must mean one thing.
- Given a product with options Size and Colour, when a variant is saved with only a Size value, then it is refused.
- Given a variant "Red / M" exists, when another variant "Red / M" is saved on the same product, then it is refused.
- Given an option value that a variant uses, when the value is deleted, then it is refused.

**CAT-07 — Money and GST are stored exactly.**
*Why:* `NUMERIC(12,2)`, `CHECK (price >= 0)`; NZ GST is 15% or 0% (exempt or zero-rated).
- Given a regular price of `19.999`, when saved, then it is refused (at most 2 decimal places).
- Given a price of `-1`, then it is refused. Given `0`, then it is allowed (free items).
- Given a product GST rate of `12.5`, then it is refused; `15` and `0` are allowed.

**CAT-08 — Products and variants are never hard-deleted.**
*Why:* past sales, invoices and returns point to them (`RESTRICT`).
- Given a variant that has been sold, when the product is deleted, then the product and its variants are soft-deleted, they disappear from lists and the till, and past invoices still show their names and SKUs.
- Given a deleted product, when an admin lists deleted products, then it can be restored with its variants.

**CAT-09 — Only sellable variants appear at the till.**
- Given an inactive product, or an inactive variant of an active product, when the till searches for it, then it isn't found.
- Given the product is made active again, then its active variants are found again.

**CAT-10 — Till search finds products by part of the name, or by exact SKU or barcode.**
*Why:* a trigram (`pg_trgm`) index on `products.name` makes "contains" search fast.
- Given "Classic T-shirt", when the till searches "shirt" or "CLASSIC", then it is found.
- Given SKU `TS-RED-M`, when the till searches `ts-red-m`, then exactly that variant is returned first.
- Given a search shorter than 2 characters, then no search is run (avoids returning the whole catalogue).
- Given many matches, then at most 20 results are returned.

**CAT-11 — The catalogue never changes stock.**
*Why:* every stock change must be recorded as a stock movement with a reason (STK).
- Given a product update that includes `stock_quantity`, when it is saved, then the stock is unchanged (the field is ignored or refused).
- Given a new variant, then its stock starts at 0; opening stock is entered as a stock movement.
- Given a product with `track_stock = false` (e.g. a service), then stock is not shown and never checked when selling.

---

## C. Images

**CAT-12 — Product images are stored in the business's own folder, chosen by the app, never by the request.**
*Why:* image storage is per business (`{acronym}/products/{product_id}/{uuid}.jpg`), TEN-19.
- Given business acme, when an image is uploaded for product 7, then the file is stored under `acme/products/7/` with a random file name.
- Given an upload request that includes a path or file name, then it is ignored; the file name is always generated.

**CAT-13 — Only real images of a sensible size are accepted.**
- Given a JPEG, PNG or WebP up to 5 MB, then it is accepted.
- Given a PDF renamed to `.jpg`, or a 6 MB image, then it is refused.
- Given a product that already has 10 images, when another is uploaded, then it is refused.

**CAT-14 — Each product with images has exactly one primary image.**
- Given a product with no images, when the first is uploaded, then it becomes primary.
- Given the primary image is deleted, then the next image (by sort order) becomes primary.
- Given an image is linked to a variant, then it belongs to that variant's product (it can't be linked to another product's variant).

**CAT-15 — Deleting an image removes its file.**
- Given an image, when it is deleted, then the row and the file are both removed.

---

## D. Tags

**CAT-16 — Tags are shared across products and matched ignoring case.**
*Why:* `tags.slug` is unique; tags help filtering ("summer", "kids").
- Given a tag "Summer" exists, when a product is tagged "summer", then the existing tag is used (no duplicate).
- Given products tagged "summer", when products are filtered by that tag, then only those products are returned.
- Given a tag no product uses any more, then it can be deleted.

---

## E. Who can do what

**CAT-17 — Viewing needs `products.view`; changing the catalogue needs `products.manage`; changing regular prices or cost prices needs `prices.manage`.**
*Why:* ADR-002; a till user must find products but shouldn't edit them.
- Given a Salesperson (`products.view` only), when they search or list products, then it works; when they create or edit a product, then it is refused (403).
- Given a user with `products.manage` but not `prices.manage`, when they edit a product's name, then it works; when they change a variant's price, then it is refused (403).

**CAT-18 — Cost prices are only shown to users with `prices.manage`.**
*Why:* cost and margin are commercially sensitive.
- Given a Salesperson, when they view a product, then `cost_price` is not in the response.
- Given a Manager (`prices.manage`), then `cost_price` is included.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| CAT-01 | Unique category slugs, one level of nesting | Planned |
| CAT-02 | Categories in use can't be deleted | Planned |
| CAT-03 | Every product has a variant | Planned |
| CAT-04 | Exactly one default variant | Planned |
| CAT-05 | Unique SKUs and barcodes (case-insensitive) | Planned |
| CAT-06 | Option values define variants uniquely | Planned |
| CAT-07 | Exact money and valid GST | Planned |
| CAT-08 | Soft delete only, history kept | Planned |
| CAT-09 | Only sellable variants at the till | Planned |
| CAT-10 | Till search by name, SKU, barcode | Planned |
| CAT-11 | Catalogue never changes stock | Planned |
| CAT-12 | Images in the business's folder | Planned |
| CAT-13 | Image type, size and count limits | Planned |
| CAT-14 | One primary image | Planned |
| CAT-15 | Deleting an image removes the file | Planned |
| CAT-16 | Shared, case-insensitive tags | Planned |
| CAT-17 | Permissions for view, manage, prices | Planned |
| CAT-18 | Cost price only with prices.manage | Planned |

## Schema changes this spec implies

- `product_variants.sku` and `barcode`: store as `citext` (or normalise to upper case) so the unique indexes ignore case (CAT-05).
- `products.gst_rate`: add `CHECK (gst_rate IN (0, 15))` (CAT-07).
- `categories`: the one-level rule (CAT-01) is checked by the application; a trigger could enforce it later.

## Open questions

- Should SKUs be generated automatically when left empty (e.g. `TS-0001`), or always typed by staff?
- Limit on variants per product (e.g. 100), to stop a 10 × 10 × 10 option explosion?
- Should a deleted category's products move to "Uncategorised" instead of blocking the delete?
- Are 5 MB and 10 images per product the right limits for the MVP?
