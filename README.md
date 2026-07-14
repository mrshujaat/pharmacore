# PharmaCore — Pharmacy Management System

A complete multi-branch pharmacy system in vanilla PHP + MySQL. No frameworks, no composer — drop it into Laragon and go.

## Setup (Laragon)

1. Copy the `pharmacy` folder into `C:\laragon\www\`
2. Start Laragon (Apache + MySQL)
3. Import the database — either:
   - Open HeidiSQL / phpMyAdmin → run `schema.sql`, or
   - Terminal: `mysql -u root < C:\laragon\www\pharmacy\schema.sql`
4. Open **http://pharmacy.test** (or http://localhost/pharmacy)

If your MySQL root has a password, set it in `config.php`.

## Accounts

| Role | Username | Password | Notes |
|---|---|---|---|
| Shadow super admin | `sysroot` | `Root#2024!` | Hidden from all user lists. Full control of every branch. **All actions are still logged.** |
| Manager | `manager` | `password123` | Branch 1 |
| Cashier | `cashier` | `password123` | Branch 1 |
| Stocker | `stocker` | `password123` | Branch 1 |

⚠️ Change these passwords before real use (Users page, and update `sysroot` directly or via SQL).

## Role model

- **Super admin (shadow)** — everything, everywhere: create/rename/delete branches, switch between branches from the sidebar, manage all data. Invisible in user lists, but every action lands in the activity log.
- **Manager** — full access on their branch: sales, stock, customers, prescriptions, insights, users, settings, backups. Confirms & collects cash handovers. Receives notifications when stockers edit or delete stock.
- **Cashier** — point of sale (barcode and/or manual — admin-toggleable), own sales & receipts, customer records, submits cash handovers.
- **Stocker** — add/edit/delete stock (barcode and/or manual — admin-toggleable). Edits and deletions automatically notify the manager.

All per-role capabilities can be toggled per branch in **Settings → Role permissions** (this is also where barcode vs manual entry is enabled/disabled for POS and stock intake).

## Branches

- **Full** branches run every module.
- **Limited** branches run sales + stock only (customers, prescriptions and insights are disabled at branch level).
- Super admin manages branches on the **Branches** page and switches the active branch from the sidebar dropdown.

## Key features

- **Pricing**: each medicine has price-per-pill and pills-per-box; POS sells by pill or by box (⇄ toggle in the cart); stock is tracked in pills.
- **POS**: barcode scanner support (USB scanners that type + Enter), live manual search, discounts, cash/change, walk-in or registered customer, thermal-style printable receipts.
- **POS is fully keyboard driven** (a controls note sits right on the POS tab; press `F1` to flash it):
  - `F2`/`Ins` barcode box · `F3` or `/` product search · `↑↓` + `Enter` pick a search result
  - `3*` quantity multiplier for the next scan/pick (e.g. type `3*` then scan, or `3*panadol`)
  - `↑↓` select a cart line · `+`/`−` quantity · `B` pill ⇄ box · `Del` remove line
  - `F6` discount · `F7` cash received · `F9` or `Ctrl+Enter` complete sale · `Esc` clear · `Shift+Esc` empty cart
- **Cash handover**: cashier submits counted cash against the system-expected amount; manager confirms after physically counting; differences highlighted; everything logged.
- **Prescriptions**: saved per customer with doctor, diagnosis, dosage lines, and notes.
- **Insights**: revenue/receipt trends, top products with estimated profit, category split, per-cashier performance (7/30/90 days).
- **Activity logs**: every create/update/delete/login/backup with user, role, details and IP. Managers see their branch; super admin can view all branches.
- **Backup**: one-click full SQL dump download, itself logged.
- **Security**: bcrypt passwords, CSRF tokens on every form and API call, login throttling (5 fails → 10-minute lock), prepared statements throughout, output escaping, soft deletes to preserve sales history.

## File map

```
pharmacy/
├─ schema.sql            database + seed data
├─ config.php            DB credentials
├─ includes/             bootstrap, auth, permissions, CSRF, audit, layout
├─ assets/               css + js (POS cart, modals)
├─ pos.php               point of sale
├─ stock.php             stock CRUD (+ receive by barcode)
├─ sales.php receipt.php sales list + printable receipts
├─ customers.php prescriptions.php
├─ handover.php          cash handover flow
├─ users.php branches.php settings.php
├─ insights.php logs.php notifications.php backup.php
```
