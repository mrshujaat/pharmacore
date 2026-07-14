<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('pos.use');
$bid = active_branch_id();
$cur = setting('currency', 'SAR');

$canBarcode = has_perm('pos.barcode');
$canManual  = has_perm('pos.manual');

/* ---------- JSON API (same page) ---------- */
$api = $_GET['api'] ?? '';

if ($api === 'search' && $canManual) {
    $term = '%' . trim($_GET['q'] ?? '') . '%';
    $rows = q("SELECT id, name, generic_name, category, barcode, pills_per_box, price_per_pill, stock_pills
               FROM medicines WHERE branch_id = ? AND active = 1
               AND (name LIKE ? OR generic_name LIKE ? OR category LIKE ?)
               ORDER BY name LIMIT 25", [$bid, $term, $term, $term])->fetchAll();
    json_out($rows);
}

if ($api === 'barcode' && $canBarcode) {
    $code = trim($_GET['code'] ?? '');
    $row = q("SELECT id, name, generic_name, pills_per_box, price_per_pill, stock_pills
              FROM medicines WHERE branch_id = ? AND active = 1 AND barcode = ? LIMIT 1", [$bid, $code])->fetch();
    json_out($row ?: ['error' => 'No product with barcode ' . $code]);
}

if ($api === 'checkout' && is_post()) {
    csrf_verify();
    $payload = json_decode(file_get_contents('php://input'), true);
    $items = $payload['items'] ?? [];
    $discount = max(0, (float)($payload['discount'] ?? 0));
    $cash = max(0, (float)($payload['cash'] ?? 0));
    $customerId = !empty($payload['customer_id']) ? (int)$payload['customer_id'] : null;

    if (!$items) json_out(['error' => 'Cart is empty.'], 422);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $subtotal = 0;
        $prepared = [];

        foreach ($items as $it) {
            $med = q('SELECT * FROM medicines WHERE id = ? AND branch_id = ? AND active = 1 FOR UPDATE',
                     [(int)$it['id'], $bid])->fetch();
            if (!$med) throw new Exception('A product in the cart no longer exists.');

            $unit = $it['unit'] === 'box' ? 'box' : 'pill';
            $qty  = max(1, (int)$it['qty']);
            $pills = $unit === 'box' ? $qty * (int)$med['pills_per_box'] : $qty;

            if ($pills > (int)$med['stock_pills']) {
                throw new Exception($med['name'] . ': only ' . $med['stock_pills'] . ' pills in stock.');
            }
            $unitPrice = $unit === 'box'
                ? round($med['price_per_pill'] * $med['pills_per_box'], 2)
                : (float)$med['price_per_pill'];
            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal += $lineTotal;
            $prepared[] = compact('med', 'unit', 'qty', 'pills', 'unitPrice', 'lineTotal');
        }

        $discount = min($discount, $subtotal);
        $total = round($subtotal - $discount, 2);
        if ($cash < $total) throw new Exception('Cash received is less than the total.');

        $inv = next_invoice_no($bid);
        q('INSERT INTO sales (branch_id, invoice_no, customer_id, cashier_id, subtotal, discount, total, cash_received, change_due)
           VALUES (?,?,?,?,?,?,?,?,?)',
          [$bid, $inv, $customerId, $u['id'], $subtotal, $discount, $total, $cash, round($cash - $total, 2)]);
        $saleId = (int)$pdo->lastInsertId();

        foreach ($prepared as $p) {
            q('INSERT INTO sale_items (sale_id, medicine_id, name_snapshot, unit, qty, pills_total, unit_price, line_total)
               VALUES (?,?,?,?,?,?,?,?)',
              [$saleId, $p['med']['id'], $p['med']['name'], $p['unit'], $p['qty'], $p['pills'], $p['unitPrice'], $p['lineTotal']]);
            q('UPDATE medicines SET stock_pills = stock_pills - ? WHERE id = ?', [$p['pills'], $p['med']['id']]);
        }

        $pdo->commit();
        log_audit('create', 'sale', $saleId, ['invoice' => $inv, 'total' => $total, 'items' => count($prepared)]);
        json_out(['ok' => true, 'sale_id' => $saleId, 'invoice' => $inv]);
    } catch (Exception $ex) {
        $pdo->rollBack();
        json_out(['error' => $ex->getMessage()], 422);
    }
}

/* ---------- Page ---------- */
$customers = has_perm('customers.manage')
    ? q('SELECT id, name FROM customers WHERE branch_id = ? ORDER BY name', [$bid])->fetchAll()
    : [];

page_header('Point of sale');
?>
<div class="pos-grid"
     data-csrf="<?= csrf_token() ?>"
     data-currency="<?= e($cur) ?>"
     id="pos"
>
  <div>
    <div class="card pad">
      <?php if ($canBarcode): ?>
        <div class="pos-scan">
          <input type="text" id="barcodeInput" placeholder="⌁ Scan barcode, then Enter…" autofocus>
          <span class="mult-badge" id="multBadge" style="display:none"></span>
        </div>
        <p class="kbd-hint"><kbd>F2</kbd> jumps here · type <kbd>3*</kbd> before scanning to add 3 at once</p>
      <?php endif; ?>

      <?php if ($canManual): ?>
        <div class="pos-scan" style="margin-top:<?= $canBarcode ? '12px' : '0' ?>">
          <input type="search" id="searchInput" placeholder="Search by name, generic name or category…" <?= $canBarcode ? '' : 'autofocus' ?>>
          <?php if (!$canBarcode): ?><span class="mult-badge" id="multBadge" style="display:none"></span><?php endif; ?>
        </div>
        <p class="kbd-hint"><kbd>F3</kbd> or <kbd>/</kbd> jumps here · <kbd>↑</kbd><kbd>↓</kbd> pick a result · <kbd>Enter</kbd> adds it</p>
      <?php endif; ?>

      <?php if (!$canBarcode && !$canManual): ?>
        <p class="muted">Both barcode and manual entry are disabled for your role. Ask an administrator to enable one in Settings.</p>
      <?php endif; ?>

      <div class="pos-results" id="results"></div>
    </div>

    <div class="card pad kbd-card mt" id="kbdCard">
      <h2>⌨ Keyboard controls <small class="muted" style="font-weight:400">— press <kbd>F1</kbd> any time to flash this note</small></h2>
      <div class="kbd-grid">
        <div><kbd>F2</kbd> / <kbd>Ins</kbd><span>Jump to barcode box</span></div>
        <div><kbd>F3</kbd> / <kbd>/</kbd><span>Jump to product search</span></div>
        <div><kbd>3</kbd><kbd>*</kbd><span>Multiplier — next item ×3 (works before a scan or a search pick)</span></div>
        <div><kbd>↑</kbd> <kbd>↓</kbd><span>Select a cart line (or a search result while searching)</span></div>
        <div><kbd>+</kbd> / <kbd>−</kbd><span>Change quantity of the selected line</span></div>
        <div><kbd>B</kbd><span>Toggle selected line between pill ⇄ box</span></div>
        <div><kbd>Del</kbd><span>Remove the selected line</span></div>
        <div><kbd>F6</kbd><span>Jump to discount</span></div>
        <div><kbd>F7</kbd><span>Jump to cash received</span></div>
        <div><kbd>F9</kbd> / <kbd>Ctrl</kbd>+<kbd>Enter</kbd><span>Complete sale &amp; print receipt</span></div>
        <div><kbd>Esc</kbd><span>Clear search / multiplier / selection</span></div>
        <div><kbd>Shift</kbd>+<kbd>Esc</kbd><span>Empty the whole cart</span></div>
      </div>
    </div>
  </div>

  <div class="cart" id="cart">
    <h3><?= e(setting('pharmacy_name', APP_NAME)) ?></h3>
    <div class="rc-meta"><?= e(get_branch($bid)['name'] ?? '') ?> · <?= date('d/m/Y') ?></div>
    <hr class="rc-sep">
    <div class="cart-lines" id="cartLines"><div class="muted center">— cart is empty —</div></div>
    <hr class="rc-sep">
    <div class="tot"><span>Subtotal</span><span id="tSub">0.00</span></div>
    <div class="tot"><span>Discount</span>
      <span style="width:90px"><input type="number" min="0" step="0.01" value="0" id="tDisc"></span></div>
    <div class="tot big"><span>TOTAL <?= e($cur) ?></span><span id="tTotal">0.00</span></div>
    <hr class="rc-sep">
    <div class="tot"><span>Cash received</span>
      <span style="width:110px"><input type="number" min="0" step="0.01" id="tCash" placeholder="0.00"></span></div>
    <div class="tot"><span>Change</span><span id="tChange">0.00</span></div>

    <?php if ($customers): ?>
      <hr class="rc-sep">
      <select id="customerSel" style="font-family:var(--mono);font-size:12px">
        <option value="">Walk-in customer</option>
        <?php foreach ($customers as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>

    <button class="btn" id="btnCheckout">Complete sale & print receipt <span class="btn-kbd">F9</span></button>
    <div id="posError" class="flash error" style="display:none;margin-top:10px"></div>
  </div>
</div>

<script>window.POS_ACTIVE = true;</script>
<?php page_footer();
