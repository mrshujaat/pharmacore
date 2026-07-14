<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
require_perm('prescriptions.manage');
$bid = active_branch_id();

if (is_post()) {
    csrf_verify();
    $act = $_POST['action'] ?? '';

    if ($act === 'create') {
        // Build items JSON from parallel arrays
        $items = [];
        foreach (($_POST['med'] ?? []) as $i => $med) {
            $med = trim($med);
            if ($med === '') continue;
            $items[] = [
                'medicine' => $med,
                'dosage'   => trim($_POST['dosage'][$i] ?? ''),
                'duration' => trim($_POST['duration'][$i] ?? ''),
            ];
        }
        if (!$items) { flash('error', 'Add at least one medicine line.'); redirect('prescriptions.php'); }
        q('INSERT INTO prescriptions (branch_id, customer_id, doctor_name, diagnosis, items, notes, created_by)
           VALUES (?,?,?,?,?,?,?)',
          [$bid, (int)$_POST['customer_id'], trim($_POST['doctor_name']) ?: null,
           trim($_POST['diagnosis']) ?: null, json_encode($items, JSON_UNESCAPED_UNICODE),
           trim($_POST['notes']) ?: null, $u['id']]);
        log_audit('create', 'prescription', (int)db()->lastInsertId(), ['customer_id' => (int)$_POST['customer_id']]);
        flash('success', 'Prescription saved to customer record.');
    } elseif ($act === 'delete') {
        $id = (int)$_POST['id'];
        $p = q('SELECT id FROM prescriptions WHERE id=? AND branch_id=?', [$id, $bid])->fetch();
        if ($p) {
            q('DELETE FROM prescriptions WHERE id=?', [$id]);
            log_audit('delete', 'prescription', $id);
            flash('success', 'Prescription deleted.');
        }
    }
    redirect('prescriptions.php');
}

$customerFilter = (int)($_GET['customer'] ?? 0);
$params = [$bid];
$where = 'p.branch_id = ?';
if ($customerFilter) { $where .= ' AND p.customer_id = ?'; $params[] = $customerFilter; }

$rows = q("SELECT p.*, c.name customer, u.full_name creator
           FROM prescriptions p
           JOIN customers c ON c.id = p.customer_id
           LEFT JOIN users u ON u.id = p.created_by
           WHERE $where ORDER BY p.id DESC LIMIT 200", $params)->fetchAll();
$customers = q('SELECT id, name FROM customers WHERE branch_id = ? ORDER BY name', [$bid])->fetchAll();

page_header('Prescriptions');
?>
<div class="toolbar">
  <form method="get" style="display:flex;gap:10px">
    <select name="customer" style="width:240px" onchange="this.form.submit()">
      <option value="">All customers</option>
      <?php foreach ($customers as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $customerFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <div class="spacer"></div>
  <button class="btn" data-modal="modalNew" <?= $customers ? '' : 'disabled title="Add a customer first"' ?>>+ Save prescription</button>
</div>

<div class="grid cols-2">
<?php if (!$rows): ?>
  <div class="card pad muted">No saved prescriptions<?= $customerFilter ? ' for this customer' : '' ?>. Prescriptions saved here appear on the customer's record for future visits.</div>
<?php endif;
foreach ($rows as $p): $items = json_decode($p['items'], true) ?: []; ?>
  <div class="card pad">
    <div style="display:flex;justify-content:space-between;align-items:start">
      <div>
        <h2>℞ <?= e($p['customer']) ?></h2>
        <small class="muted">
          <?= $p['doctor_name'] ? 'Dr. ' . e($p['doctor_name']) . ' · ' : '' ?>
          <?= $p['diagnosis'] ? e($p['diagnosis']) . ' · ' : '' ?>
          <?= date('d M Y', strtotime($p['created_at'])) ?>
          <?= $p['creator'] ? ' · saved by ' . e($p['creator']) : '' ?>
        </small>
      </div>
      <form method="post" data-confirm="Delete this saved prescription?">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <button class="btn danger sm">Delete</button>
      </form>
    </div>
    <table class="data mt">
      <thead><tr><th>Medicine</th><th>Dosage</th><th>Duration</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['medicine'] ?? '') ?></td>
          <td><?= e($it['dosage'] ?? '') ?></td>
          <td><?= e($it['duration'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($p['notes']): ?><p class="muted" style="margin-bottom:0"><?= e($p['notes']) ?></p><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>

<div class="modal-back" id="modalNew">
  <div class="modal">
    <h2>Save prescription</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div class="field"><label>Customer *</label>
          <select name="customer_id" required>
            <?php foreach ($customers as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $customerFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="field"><label>Doctor</label><input type="text" name="doctor_name"></div>
        <div class="field full"><label>Diagnosis</label><input type="text" name="diagnosis"></div>
      </div>

      <label>Medicines</label>
      <div id="rxLines">
        <div class="form-grid" style="grid-template-columns:2fr 2fr 1fr;margin-bottom:6px">
          <input type="text" name="med[]" placeholder="Medicine">
          <input type="text" name="dosage[]" placeholder="Dosage, e.g. 1 pill twice daily">
          <input type="text" name="duration[]" placeholder="Duration">
        </div>
      </div>
      <button type="button" class="btn ghost sm" onclick="
        const l = document.querySelector('#rxLines .form-grid').cloneNode(true);
        l.querySelectorAll('input').forEach(i => i.value = '');
        document.getElementById('rxLines').appendChild(l);">+ Add line</button>

      <div class="field mt"><label>Notes</label><textarea name="notes" rows="2"></textarea></div>
      <div class="actions">
        <button type="button" class="btn ghost" data-close>Cancel</button>
        <button class="btn">Save prescription</button>
      </div>
    </form>
  </div>
</div>
<?php page_footer();
