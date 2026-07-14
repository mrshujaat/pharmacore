<?php
function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function money($n): string {
    return number_format((float)$n, 2);
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

function flash(string $type = null, string $msg = null) {
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function is_post(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/** Generates a sequential-looking, unique invoice number per branch. */
function next_invoice_no(int $branchId): string {
    $count = q('SELECT COUNT(*) c FROM sales WHERE branch_id = ?', [$branchId])->fetch()['c'];
    return sprintf('INV-%02d-%s-%04d', $branchId, date('ymd'), $count + 1);
}
