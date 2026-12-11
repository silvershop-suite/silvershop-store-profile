# SilverShop Store Profile

Central **shop identity + address** for [SilverShop](https://github.com/silvershop/silvershop-core), on
SiteConfig — one place for the shop name, legal name, VAT number, contact details, logo and a structured store
address, shared by other modules (invoicing seller, shipping-labels sender, …).

Core silvershop has no shop address (only allowed countries / base currency / from-email), so each module
rolled its own seller/sender identity and they diverged. This module makes it a single source of truth.

## What it adds

- **`StoreProfileExtension`** on `SilverStripe\SiteConfig\SiteConfig`, in a **Store profile** area under
  **Settings → Shop**:
  - Identity: `ShopName` (the public or trade name), `LegalName` (the name as registered, which invoices print first),
    `VatNumber`, `RegistrationNumber` (chamber of commerce or trade register), `ContactEmail`, `ContactPhone`, and a `Logo`.
  - Structured store address: street, line 2, postcode, city, region, ISO country — with **labels and
    formatting from [silvershop-suite/address-formats](https://github.com/silvershop-suite/silvershop-address-formats)** (the
    region field auto-hides for countries that don't use one).
- Accessors for consumers: `StoreProfileName()` (ShopName → LegalName → site title), `StoreLegalName()` (LegalName → ShopName →
  site title), `StoreTradingName()` (the shop name when it is not the legal name), `StoreRegistrationLabel()` ("Registration
  number (KVK)"; `StoreRegistrationLabel(true)` gives "KVK"), `hasStoreAddress()`, `StoreAddressData()` (generic array),
  `StoreFormattedAddress($html)`.

The registration number has its name per country: KVK (NL), KBO/BCE (BE), HRB (DE), SIREN/SIRET (FR), RCS (LU), FN (AT). Add or
change one:

```yaml
SilverStripe\SiteConfig\SiteConfig:
  registration_labels:
    CH: 'UID'
```

### After the update to 1.2

Run `dev/build`. The field "Legal / trading name" is now **Legal name**: the name as registered (e.g. "Example Trading B.V."),
which [invoicing](https://github.com/silvershop-suite/silvershop-invoicing) 1.4 prints first on invoices, with the shop name as
"trading as" when it is different. Fill in the **registration number** too (in the Netherlands the KVK number, which an invoice
needs).

## Consumers (soft dependency)

[invoicing](https://github.com/silvershop-suite/silvershop-invoicing) (seller) and shipping-labels (sender) use the store
profile when it's present and filled, and fall back to their own fields otherwise — so each still works
standalone. Nothing hard-requires store-profile.

## Installation

```bash
composer require silvershop-suite/store-profile
```

Then run `dev/build` and fill in **Settings → Shop → Store profile**. Requires
[silvershop-suite/address-formats](https://github.com/silvershop-suite/silvershop-address-formats) (installed automatically).

## Status

Identity + registration number + structured address + logo, consumed by invoicing and shipping-labels. i18n: en, nl, de, fr,
es, it. Not yet included (future): bank/IBAN details; multi-store scoping. Invoicing keeps its own registration-number field as a
fallback. See
[`PLAN-store-profile-address.md`](journal/PLAN-store-profile-address.md) in the consuming project.

## Licence

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.
