# Spec 04 — Pricing: regular, scheduled, promotional and discount prices

> **Prefix:** `PRC` · **Status:** Draft · **Related:** ADR-002 (permissions), tables `product_variants` (`price`), `variant_prices`, `sale_items`, `company_profile` (`prices_include_gst`, `default_gst_rate`)

Pricing answers one question: **what does this variant cost right now, and why?** The regular price lives on the variant (CAT spec). This spec covers the rules that change it over time, how the till picks the final price, and manual discounts at the till.

**Terms**
- *Regular price*: `product_variants.price`.
- *Price rule*: a row in `variant_prices` (kind `scheduled`, `promotional` or `discount`).
- *Base price*: the regular price, or the latest scheduled price that has started.
- *Business time*: the business's local time zone (Pacific/Auckland for the MVP). Stored in UTC.

---

## A. Price rules

**PRC-01 — A price rule has a valid kind, value type and value.**
*Why:* `variant_prices` CHECK constraints; a wrong value would charge the wrong amount.
- Given `value_type = percent_off`, when the value is 0 or above 100, then it is refused; 10 is allowed.
- Given `value_type = amount_off`, when the value is 0 or negative, then it is refused.
- Given `value_type = fixed_price`, when the value is negative or has more than 2 decimals, then it is refused; 0 is allowed.
- Given `kind = scheduled`, when `value_type` is not `fixed_price`, then it is refused (a scheduled change sets a new regular price).

**PRC-02 — Time windows make sense for each kind.**
- Given any rule, when `ends_at` is not after `starts_at`, then it is refused.
- Given a `promotional` or `discount` rule without `ends_at`, then it is refused (they are temporary).
- Given a `scheduled` rule with an `ends_at`, then it is refused (it is the new normal price from then on).

**PRC-03 — A variant can't have two promotional prices at the same time.**
*Why:* overlapping campaigns confuse staff and customers; the database exclusion constraint is a stretch goal, so the application checks first.
- Given "Summer sale" on variant V from 1 to 31 January, when another promotional rule on V from 20 January to 10 February is saved, then it is refused.
- Given the first rule is deactivated, then the second is allowed.
- Given a discount rule overlapping a promotional rule, then it is allowed (PRC-05 picks the lowest).

**PRC-04 — Dates are entered and shown in business time, and stored in UTC.**
- Given a promotion "from 1 April", then it starts at 00:00 Pacific/Auckland on 1 April (11:00 UTC on 31 March during NZ standard time), including across daylight-saving changes.

---

## B. Working out the price

**PRC-05 — The till price is the lowest of the base price and every active promotional or discount rule applied to it. Rules don't stack.**
*Why:* one simple, explainable rule for the MVP.
- Given regular price $30.00 and a scheduled price of $34.00 that started yesterday, then the base price is $34.00.
- Given base $34.00, a promotion at $29.00 and a 10% discount ($30.60), then the till price is $29.00 (the promotion), not $26.10.
- Given a rule that is inactive, not started yet, or already ended, then it is ignored.

**PRC-06 — A price is never below zero, and percentages round to the cent.**
- Given base $5.00 and an amount-off rule of $8.00, then the price is $0.00.
- Given base $19.99 and 15% off, then the price is $16.99 ($16.9915 rounded half up to the cent).

**PRC-07 — Every price the till shows can be explained.**
*Why:* staff and customers ask "why is it this price?".
- Given any variant at any moment, when its price is asked for, then the answer includes the regular price, the base price, the final price, and the rule used (id, kind, label), or "regular price" if none.

**PRC-08 — A completed sale keeps the price it was sold at.**
*Why:* `sale_items` stores the original price, the charged price and the rule used; invoices must never change afterwards.
- Given a sale completed at $29.00 during "Summer sale", when the promotion is later edited or deleted, then the sale and its invoice still show $29.00 and "Summer sale".

---

## C. Manual discounts at the till

**PRC-09 — Only users with `sales.discount` can give a manual discount, on a line or on the whole sale.**
- Given a Salesperson whose `sales.discount` was revoked, when they add a manual discount, then it is refused (403).
- Given a user with `sales.discount`, when they give 10% off one line, then only that line changes.
- Given a whole-sale discount of $5.00 on a $50.00 sale, then it is shared across the lines in proportion to their totals, so each line's GST stays correct.

**PRC-10 — A manual discount is applied after the automatic price, can't make anything negative, and records who gave it and why.**
- Given a line at $29.00 (promotion) and a manual 10% discount, then the line is $26.10.
- Given a manual discount larger than the line, then it is refused.
- Given any manual discount, then the sale line stores the discount, the user who gave it and an optional reason.

---

## D. GST

**PRC-11 — GST is worked out from the final charged price.**
*Why:* NZ prices usually include GST (`company_profile.prices_include_gst = true`, 15%).
- Given prices include GST and a line total of $23.00 at 15%, then the GST part is $3.00 (total × 3/23) and the price excluding GST is $20.00.
- Given a product with GST rate 0, then the GST part is $0.00.
- Given prices exclude GST, then GST is added on top: $20.00 + $3.00.

---

## E. Managing price rules

**PRC-12 — Creating, editing or ending price rules needs `prices.manage`, and records who did it.**
- Given a Salesperson, when they create a promotion, then it is refused (403).
- Given a Manager, when they create one, then `created_by_user_id` is the Manager.

**PRC-13 — A rule that has already started can't be rewritten, only ended or deactivated.**
*Why:* past sales point to the rule; changing it would rewrite why they were priced that way.
- Given a promotion that started yesterday, when its value is changed, then it is refused.
- Given the same promotion, when it is ended now (setting `ends_at` to now) or deactivated, then it is allowed.
- Given a rule that hasn't started yet, then it can be edited freely or deleted.

---

## Test checklist

| ID | Rule | Status |
|---|---|---|
| PRC-01 | Valid kind, value type and value | Planned |
| PRC-02 | Sensible time windows per kind | Planned |
| PRC-03 | No overlapping promotions | Planned |
| PRC-04 | Business time in, UTC stored | Planned |
| PRC-05 | Lowest price wins, no stacking | Planned |
| PRC-06 | Never below zero, rounded to the cent | Planned |
| PRC-07 | Every price is explainable | Planned |
| PRC-08 | Completed sales keep their price | Planned |
| PRC-09 | Manual discounts need sales.discount | Planned |
| PRC-10 | Manual discounts after automatic, audited | Planned |
| PRC-11 | GST from the final price | Planned |
| PRC-12 | prices.manage to change rules, audited | Planned |
| PRC-13 | Started rules can only be ended | Planned |

## Open questions

- Should rules stack later (e.g. promotion plus a loyalty discount), or stay "lowest wins"?
- Should there be a maximum manual discount (e.g. 20%) above which a Manager must approve?
- Should a promotion be creatable for a whole category or tag at once (many variants in one step)?
- Cash rounding to 10 cents (NZ has no 1c or 5c coins) belongs to payments (PAY). Confirm it should not change the price itself.
