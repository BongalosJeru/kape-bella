<?php
// ============================================================
// kiosk.php — Kapé Bella Customer Kiosk
// PUBLIC PAGE: No login required. Read-only product display
// + customer order submission.
// SECURITY: No session data, no admin data exposed.
//           All inputs sanitized. Prepared statements only.
//           Rate limiting via session to prevent order spam.
// ============================================================

session_start();
include 'db.php';

// --- CSRF Token Generation ---
if (empty($_SESSION['kiosk_csrf_token'])) {
    $_SESSION['kiosk_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['kiosk_csrf_token'];

// --- Rate Limiting: max 5 orders per 10 minutes per session ---
if (!isset($_SESSION['kiosk_order_count'])) {
    $_SESSION['kiosk_order_count'] = 0;
    $_SESSION['kiosk_order_window'] = time();
}
if (time() - $_SESSION['kiosk_order_window'] > 600) {
    $_SESSION['kiosk_order_count'] = 0;
    $_SESSION['kiosk_order_window'] = time();
}

$order_success = false;
$order_error   = '';
$order_no_generated = '';

// --- Handle Order Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {

    // CSRF check
    if (!isset($_POST['csrf_token']) || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        $order_error = 'Invalid request. Please try again.';
    }
    // Rate limit check
    elseif ($_SESSION['kiosk_order_count'] >= 5) {
        $order_error = 'Too many orders placed. Please wait a few minutes.';
    }
    else {
        $customer_name  = trim(htmlspecialchars($_POST['customer_name'] ?? '', ENT_QUOTES, 'UTF-8'));
        $product_names  = $_POST['product_name'] ?? [];
        $sizes          = $_POST['size'] ?? [];
        $quantities     = $_POST['quantity'] ?? [];

        // Validate customer name
        if (empty($customer_name) || strlen($customer_name) > 100) {
            $order_error = 'Please enter a valid name (max 100 characters).';
        }
        elseif (empty($product_names)) {
            $order_error = 'Please add at least one item to your order.';
        }
        else {
            $order_date   = date('Y-m-d');
            $dateCode     = date('Ymd');
            $randomNum    = str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
            $order_no     = 'ORD_' . $dateCode . '_' . $randomNum;
            $grand_total  = 0;
            $valid_items  = [];

            // Validate each item
            $has_error = false;
            for ($i = 0; $i < count($product_names); $i++) {
                $pname = trim($product_names[$i]);
                $size  = trim($sizes[$i] ?? '');
                $qty   = (int)($quantities[$i] ?? 0);

                if (empty($pname) || empty($size) || $qty <= 0) continue;
                if ($qty > 100) { $order_error = 'Quantity cannot exceed 100 per item.'; $has_error = true; break; }

                // Check stock (prepared statement)
                $stock_stmt = $conn->prepare("SELECT quantity FROM inventory WHERE product_name = ? AND size = ? AND quantity > 0");
                $stock_stmt->bind_param("ss", $pname, $size);
                $stock_stmt->execute();
                $stock_result = $stock_stmt->get_result();

                if ($stock_result->num_rows === 0) {
                    $order_error = htmlspecialchars($pname) . ' (' . htmlspecialchars($size) . ') is out of stock.';
                    $has_error = true;
                    $stock_stmt->close();
                    break;
                }

                $stock_row = $stock_result->fetch_assoc();
                if ($qty > (int)$stock_row['quantity']) {
                    $order_error = 'Only ' . $stock_row['quantity'] . ' units of ' . htmlspecialchars($pname) . ' (' . htmlspecialchars($size) . ') available.';
                    $has_error = true;
                    $stock_stmt->close();
                    break;
                }
                $stock_stmt->close();

                // Get price
                $price_stmt = $conn->prepare("SELECT unit_price FROM prices WHERE product_name = ? AND size = ?");
                $price_stmt->bind_param("ss", $pname, $size);
                $price_stmt->execute();
                $price_result = $price_stmt->get_result();
                $unit_price = ($price_row = $price_result->fetch_assoc()) ? (float)$price_row['unit_price'] : 0;
                $price_stmt->close();

                $amount = $unit_price * $qty;
                $grand_total += $amount;
                $valid_items[] = ['product' => $pname, 'size' => $size, 'qty' => $qty, 'amount' => $amount];
            }

            if (!$has_error && !empty($valid_items)) {
                // Insert order header
                $ins = $conn->prepare("INSERT INTO orders (order_no, order_date, customer_name, total_amount) VALUES (?, ?, ?, ?)");
                $ins->bind_param("sssd", $order_no, $order_date, $customer_name, $grand_total);
                $ins->execute();
                $ins->close();

                // Insert items + deduct inventory (FIFO)
                foreach ($valid_items as $item) {
                    $item_stmt = $conn->prepare("INSERT INTO order_items (order_no, product_name, size, quantity, amount) VALUES (?, ?, ?, ?, ?)");
                    $item_stmt->bind_param("sssid", $order_no, $item['product'], $item['size'], $item['qty'], $item['amount']);
                    $item_stmt->execute();
                    $item_stmt->close();

                    // FIFO deduction
                    $remaining = $item['qty'];
                    $inv_stmt = $conn->prepare("SELECT id, quantity FROM inventory WHERE product_name = ? AND size = ? AND quantity > 0 ORDER BY date_received ASC");
                    $inv_stmt->bind_param("ss", $item['product'], $item['size']);
                    $inv_stmt->execute();
                    $inv_result = $inv_stmt->get_result();

                    while ($inv_row = $inv_result->fetch_assoc() and $remaining > 0) {
                        $deduct = min($remaining, $inv_row['quantity']);
                        $upd = $conn->prepare("UPDATE inventory SET quantity = quantity - ? WHERE id = ?");
                        $upd->bind_param("ii", $deduct, $inv_row['id']);
                        $upd->execute();
                        $upd->close();
                        $remaining -= $deduct;
                    }
                    $inv_stmt->close();
                }

                // Update total
                $upd_total = $conn->prepare("UPDATE orders SET total_amount = ? WHERE order_no = ?");
                $upd_total->bind_param("ds", $grand_total, $order_no);
                $upd_total->execute();
                $upd_total->close();

                $order_success = true;
                $order_no_generated = $order_no;
                $_SESSION['kiosk_order_count']++;

                // Regenerate CSRF after successful order
                $_SESSION['kiosk_csrf_token'] = bin2hex(random_bytes(32));
                $csrf_token = $_SESSION['kiosk_csrf_token'];
            } elseif (!$has_error) {
                $order_error = 'Please add at least one valid item.';
            }
        }
    }
}

// --- Fetch available products grouped ---
$menu = [];
$menu_query = $conn->prepare("
    SELECT p.product_name, s.size_label, pr.unit_price,
           COALESCE(SUM(i.quantity), 0) AS total_stock
    FROM products p
    CROSS JOIN sizes s
    LEFT JOIN prices pr ON pr.product_name = p.product_name AND pr.size = s.size_label
    LEFT JOIN inventory i ON i.product_name = p.product_name AND i.size = s.size_label
    GROUP BY p.product_name, s.size_label, pr.unit_price
    HAVING pr.unit_price IS NOT NULL
    ORDER BY p.product_name ASC, s.size_label ASC
");
$menu_query->execute();
$menu_result = $menu_query->get_result();
while ($row = $menu_result->fetch_assoc()) {
    $menu[$row['product_name']][] = $row;
}
$menu_query->close();

// --- Fetch products and sizes for dropdowns ---
$products_list = [];
$pq = $conn->prepare("SELECT product_name FROM products ORDER BY product_name ASC");
$pq->execute();
$pr = $pq->get_result();
while ($r = $pr->fetch_assoc()) $products_list[] = $r['product_name'];
$pq->close();

$sizes_list = [];
$sq = $conn->prepare("SELECT size_label FROM sizes ORDER BY size_label ASC");
$sq->execute();
$sr = $sq->get_result();
while ($r = $sr->fetch_assoc()) $sizes_list[] = $r['size_label'];
$sq->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kapé Bella — Order Kiosk</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700;900&family=Be+Vietnam+Pro:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --espresso:   #2C1810;
      --mahogany:   #7E524E;
      --caramel:    #C4854A;
      --cream:      #F5ECD7;
      --milk:       #FAF6EE;
      --steam:      rgba(255,255,255,0.07);
      --shadow:     rgba(44,24,16,0.18);
      --radius:     16px;
      --radius-sm:  8px;
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Be Vietnam Pro', sans-serif;
      background-color: var(--espresso);
      color: var(--cream);
      min-height: 100vh;
      position: relative;
    }
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      z-index: -2;
      background: url('images/background.jpg') no-repeat center center;
      background-size: cover;
      filter: brightness(0.35) saturate(50%) blur(1px);
    }
    body::after {
      content: '';
      position: fixed;
      inset: 0;
      z-index: -1;
      /* dark espresso overlay so content is always readable */
      background: rgba(20, 8, 4, 0.72);
    }

    /* ── HEADER ── */
    .kiosk-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 18px 36px;
      background: rgba(20,8,4,0.88);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(196,133,74,0.25);
      position: sticky;
      top: 0;
      z-index: 100;
    }
    .kiosk-header .brand {
      display: flex;
      align-items: center;
      gap: 14px;
    }
    .kiosk-header img {
      height: 54px;
      width: 80px;
      object-fit: cover;
      object-position: center;
      border-radius: 8px;
      border: 2px solid var(--caramel);
    }
    .kiosk-header .brand-text h1 {
      font-family: 'Playfair Display', serif;
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--cream);
      line-height: 1;
    }
    .kiosk-header .brand-text span {
      font-size: 0.75rem;
      color: var(--caramel);
      letter-spacing: 0.12em;
      text-transform: uppercase;
    }
    .staff-link {
      font-size: 0.75rem;
      color: rgba(245,236,215,0.35);
      text-decoration: none;
      letter-spacing: 0.05em;
      transition: color 0.2s;
    }
    .staff-link:hover { color: var(--caramel); }

    /* ── HERO ── */
    .kiosk-hero {
      text-align: center;
      padding: 44px 24px 28px;
    }
    .kiosk-hero h2 {
      font-family: 'Playfair Display', serif;
      font-size: clamp(2rem, 5vw, 3.2rem);
      font-weight: 900;
      color: var(--cream);
      line-height: 1.1;
    }
    .kiosk-hero h2 span { color: var(--caramel); }
    .kiosk-hero p {
      margin-top: 10px;
      font-size: 0.95rem;
      color: rgba(245,236,215,0.6);
      font-weight: 300;
    }

    /* ── LAYOUT ── */
    .kiosk-body {
      display: grid;
      grid-template-columns: 1fr 400px;
      gap: 32px;
      max-width: 1440px;
      margin: 0 auto;
      padding: 0 36px 60px;
      align-items: start;
    }
    @media (max-width: 900px) {
      .kiosk-body { grid-template-columns: 1fr; }
    }

    /* ── MENU SECTION ── */
    .section-label {
      font-size: 0.7rem;
      font-weight: 600;
      letter-spacing: 0.18em;
      text-transform: uppercase;
      color: var(--caramel);
      margin-bottom: 16px;
    }
    .product-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 20px;
    }
    .product-card {
      background: linear-gradient(145deg, rgba(80,40,20,0.82), rgba(20,8,4,0.88));
      border: 1px solid rgba(196,133,74,0.22);
      border-radius: var(--radius);
      padding: 22px 24px;
      transition: transform 0.2s, border-color 0.2s, box-shadow 0.2s;
      cursor: default;
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
    }
    .product-card:hover {
      transform: translateY(-3px);
      border-color: rgba(196,133,74,0.45);
      box-shadow: 0 8px 28px var(--shadow);
    }
    .product-card.out-of-stock {
      opacity: 0.45;
      pointer-events: none;
    }
    .product-name {
      font-family: 'Playfair Display', serif;
      font-size: 1.1rem;
      font-weight: 700;
      color: var(--cream);
      margin-bottom: 10px;
    }
    .size-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 6px 0;
      border-bottom: 1px solid rgba(255,255,255,0.06);
      font-size: 0.82rem;
    }
    .size-row:last-child { border-bottom: none; }
    .size-label { color: rgba(245,236,215,0.65); }
    .size-price { color: var(--caramel); font-weight: 600; }
    .size-stock {
      font-size: 0.7rem;
      padding: 2px 8px;
      border-radius: 20px;
    }
    .in-stock  { background: rgba(100,200,100,0.12); color: #7dd87a; }
    .low-stock { background: rgba(255,180,0,0.12);   color: #ffc55a; }
    .no-stock  { background: rgba(200,80,80,0.12);   color: #f08080; }
    .add-btn {
      margin-top: 14px;
      width: 100%;
      padding: 9px;
      background: var(--caramel);
      color: var(--espresso);
      border: none;
      border-radius: var(--radius-sm);
      font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 700;
      font-size: 0.82rem;
      letter-spacing: 0.05em;
      cursor: pointer;
      transition: background 0.2s, transform 0.1s;
    }
    .add-btn:hover  { background: #d4975e; }
    .add-btn:active { transform: scale(0.97); }

    /* ── ORDER FORM ── */
    .order-panel {
      position: sticky;
      top: 88px;
      align-self: start;
      margin-top: 28px;  /* push down to align with product grid, below section-label */
      background: linear-gradient(160deg, rgba(126,82,78,0.22), rgba(20,10,6,0.75));
      border: 1px solid rgba(196,133,74,0.25);
      border-radius: var(--radius);
      padding: 28px;
      backdrop-filter: blur(14px);
      -webkit-backdrop-filter: blur(14px);
    }
    .order-panel h3 {
      font-family: 'Playfair Display', serif;
      font-size: 1.25rem;
      font-weight: 700;
      margin-bottom: 20px;
      color: var(--cream);
    }
    .form-label {
      display: block;
      font-size: 0.72rem;
      font-weight: 600;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: var(--caramel);
      margin-bottom: 6px;
    }
    .form-input {
      width: 100%;
      padding: 11px 14px;
      background: rgba(44,24,16,0.55);
      border: 1px solid rgba(196,133,74,0.3);
      border-radius: var(--radius-sm);
      color: var(--cream);
      font-family: 'Be Vietnam Pro', sans-serif;
      font-size: 0.88rem;
      margin-bottom: 16px;
      transition: border-color 0.2s;
      outline: none;
    }
    .form-input:focus { border-color: var(--caramel); }
    .form-input option { background: var(--espresso); color: var(--cream); }
    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr 70px auto;
      gap: 8px;
      align-items: end;
      margin-bottom: 10px;
    }
    .form-row .form-input { margin-bottom: 0; }
    .remove-row-btn {
      background: rgba(200,80,80,0.2);
      color: #f08080;
      border: 1px solid rgba(200,80,80,0.3);
      border-radius: var(--radius-sm);
      width: 36px;
      height: 36px;
      cursor: pointer;
      font-size: 1.1rem;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: background 0.2s;
      flex-shrink: 0;
    }
    .remove-row-btn:hover { background: rgba(200,80,80,0.35); }
    .add-row-btn {
      width: 100%;
      padding: 9px;
      background: transparent;
      border: 1px dashed rgba(196,133,74,0.4);
      border-radius: var(--radius-sm);
      color: var(--caramel);
      font-family: 'Be Vietnam Pro', sans-serif;
      font-size: 0.82rem;
      cursor: pointer;
      margin-bottom: 18px;
      transition: border-color 0.2s, background 0.2s;
    }
    .add-row-btn:hover { border-color: var(--caramel); background: rgba(196,133,74,0.07); }
    .order-total {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 14px 0;
      border-top: 1px solid rgba(196,133,74,0.2);
      border-bottom: 1px solid rgba(196,133,74,0.2);
      margin-bottom: 18px;
      font-weight: 600;
    }
    .order-total .amount {
      font-family: 'Playfair Display', serif;
      font-size: 1.3rem;
      color: var(--caramel);
    }
    .submit-btn {
      width: 100%;
      padding: 14px;
      background: linear-gradient(135deg, var(--caramel), #a8612e);
      color: var(--espresso);
      border: none;
      border-radius: var(--radius-sm);
      font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 700;
      font-size: 0.95rem;
      letter-spacing: 0.05em;
      cursor: pointer;
      transition: opacity 0.2s, transform 0.1s;
      box-shadow: 0 4px 14px rgba(196,133,74,0.3);
    }
    .submit-btn:hover  { opacity: 0.9; }
    .submit-btn:active { transform: scale(0.98); }

    /* ── ALERTS ── */
    .alert {
      padding: 12px 16px;
      border-radius: var(--radius-sm);
      font-size: 0.85rem;
      margin-bottom: 16px;
      font-weight: 500;
    }
    .alert-error   { background: rgba(200,80,80,0.15);  border: 1px solid rgba(200,80,80,0.35);  color: #f5a0a0; }
    .alert-success { background: rgba(100,200,100,0.1); border: 1px solid rgba(100,200,100,0.3); color: #8de88a; }

    /* ── SUCCESS MODAL ── */
    .modal-backdrop {
      display: none;
      position: fixed; inset: 0;
      background: rgba(20,10,8,0.75);
      backdrop-filter: blur(6px);
      z-index: 999;
      align-items: center;
      justify-content: center;
    }
    .modal-backdrop.show { display: flex; }
    .modal {
      background: linear-gradient(160deg, #3a2018, #2C1810);
      border: 1px solid rgba(196,133,74,0.35);
      border-radius: var(--radius);
      padding: 40px 36px;
      max-width: 400px;
      width: 90%;
      text-align: center;
      animation: popIn 0.3s cubic-bezier(0.34,1.56,0.64,1);
    }
    @keyframes popIn {
      from { transform: scale(0.85); opacity: 0; }
      to   { transform: scale(1);    opacity: 1; }
    }
    .modal-icon {
      font-size: 3rem;
      margin-bottom: 14px;
      display: block;
    }
    .modal h3 {
      font-family: 'Playfair Display', serif;
      font-size: 1.5rem;
      color: var(--cream);
      margin-bottom: 8px;
    }
    .modal p {
      color: rgba(245,236,215,0.65);
      font-size: 0.88rem;
      line-height: 1.6;
      margin-bottom: 6px;
    }
    .modal .order-ref {
      display: inline-block;
      background: rgba(196,133,74,0.15);
      color: var(--caramel);
      padding: 6px 16px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
      letter-spacing: 0.08em;
      margin: 10px 0 20px;
    }
    .modal-close {
      padding: 12px 32px;
      background: var(--caramel);
      color: var(--espresso);
      border: none;
      border-radius: var(--radius-sm);
      font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 700;
      cursor: pointer;
      font-size: 0.9rem;
    }
    .modal-close:hover { background: #d4975e; }
  </style>
</head>
<body>

<!-- HEADER -->
<header class="kiosk-header">
  <div class="brand">
    <img src="kapebellalogosystem.png" alt="Kapé Bella">
    <div class="brand-text">
      <h1>Kapé Bella</h1>
      <span>Concentrated Coffee Blends</span>
    </div>
  </div>
  <a href="loginpage.php" class="staff-link">Staff Login →</a>
</header>

<!-- HERO -->
<div class="kiosk-hero">
  <h2>Order Your <span>Coffee</span><br>The Way You Like It</h2>
  <p>Fresh concentrated blends — just pick, order, and enjoy.</p>
</div>

<!-- MAIN BODY -->
<div class="kiosk-body">

  <!-- LEFT: MENU -->
  <div>
    <p class="section-label">☕ Our Menu</p>
    <div class="product-grid">
      <?php foreach ($menu as $product_name => $sizes): ?>
        <?php
          $all_out = true;
          foreach ($sizes as $s) { if ($s['total_stock'] > 0) { $all_out = false; break; } }
        ?>
        <div class="product-card <?= $all_out ? 'out-of-stock' : '' ?>">
          <div class="product-name"><?= htmlspecialchars($product_name) ?></div>
          <?php foreach ($sizes as $s): ?>
            <?php
              $stock = (int)$s['total_stock'];
              $stock_class = $stock === 0 ? 'no-stock' : ($stock <= 5 ? 'low-stock' : 'in-stock');
              $stock_label = $stock === 0 ? 'Out of stock' : ($stock <= 5 ? 'Low stock' : 'Available');
            ?>
            <div class="size-row">
              <span class="size-label"><?= htmlspecialchars($s['size_label']) ?></span>
              <span class="size-price">₱<?= number_format((float)$s['unit_price'], 2) ?></span>
              <span class="size-stock <?= $stock_class ?>"><?= $stock_label ?></span>
            </div>
          <?php endforeach; ?>
          <?php if (!$all_out): ?>
            <button class="add-btn" onclick="addToOrder('<?= htmlspecialchars($product_name, ENT_QUOTES) ?>')">
              + Add to Order
            </button>
          <?php else: ?>
            <button class="add-btn" style="background:#555; cursor:not-allowed;">Unavailable</button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- RIGHT: ORDER FORM -->
  <div>
    <form method="POST" action="kiosk.php" id="orderForm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
      <input type="hidden" name="place_order" value="1">

      <div class="order-panel">
        <h3>Your Order</h3>

        <?php if (!empty($order_error)): ?>
          <div class="alert alert-error"><?= htmlspecialchars($order_error) ?></div>
        <?php endif; ?>

        <label class="form-label">Your Name</label>
        <input type="text" name="customer_name" class="form-input"
               placeholder="e.g. Maria Santos"
               maxlength="100" required autocomplete="off"
               value="<?= isset($_POST['customer_name']) && !$order_success ? htmlspecialchars($_POST['customer_name']) : '' ?>">

        <label class="form-label">Order Items</label>
        <div id="order-rows">
          <div class="form-row order-item-row">
            <select name="product_name[]" class="form-input" required>
              <option value="">Product</option>
              <?php foreach ($products_list as $p): ?>
                <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
              <?php endforeach; ?>
            </select>
            <select name="size[]" class="form-input" required>
              <option value="">Size</option>
              <?php foreach ($sizes_list as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
              <?php endforeach; ?>
            </select>
            <input type="number" name="quantity[]" class="form-input qty-input"
                   placeholder="Qty" min="1" max="100" required value="1">
            <button type="button" class="remove-row-btn" onclick="removeRow(this)" title="Remove">×</button>
          </div>
        </div>

        <button type="button" class="add-row-btn" onclick="addOrderRow()">+ Add Another Item</button>

        <div class="order-total">
          <span>Estimated Total</span>
          <span class="amount" id="total-display">₱0.00</span>
        </div>

        <button type="submit" class="submit-btn">Place Order →</button>
      </div>
    </form>
  </div>
</div>

<!-- SUCCESS MODAL -->
<?php if ($order_success): ?>
<div class="modal-backdrop show" id="successModal">
  <div class="modal">
    <span class="modal-icon">☕</span>
    <h3>Order Placed!</h3>
    <p>Thank you! Your order has been received.<br>Please show this reference to the staff.</p>
    <div class="order-ref"><?= htmlspecialchars($order_no_generated) ?></div>
    <p style="font-size:0.78rem;">Payment and delivery will be handled at the counter.</p>
    <br>
    <button class="modal-close" onclick="document.getElementById('successModal').classList.remove('show')">
      Place Another Order
    </button>
  </div>
</div>
<?php endif; ?>

<!-- PRICE DATA for JS total calculation -->
<script>
const priceMap = <?php
  $price_data = [];
  $all_prices = $conn->prepare("SELECT product_name, size, unit_price FROM prices");
  $all_prices->execute();
  $apr = $all_prices->get_result();
  while ($r = $apr->fetch_assoc()) {
      $price_data[$r['product_name']][$r['size']] = (float)$r['unit_price'];
  }
  echo json_encode($price_data);
?>;

const productOptions = `<?php foreach ($products_list as $p): ?><option value="<?= htmlspecialchars($p, ENT_QUOTES) ?>"><?= htmlspecialchars($p) ?></option><?php endforeach; ?>`;
const sizeOptions    = `<?php foreach ($sizes_list as $s): ?><option value="<?= htmlspecialchars($s, ENT_QUOTES) ?>"><?= htmlspecialchars($s) ?></option><?php endforeach; ?>`;

function addOrderRow() {
  const container = document.getElementById('order-rows');
  const row = document.createElement('div');
  row.className = 'form-row order-item-row';
  row.innerHTML = `
    <select name="product_name[]" class="form-input" required onchange="calcTotal()">
      <option value="">Product</option>${productOptions}
    </select>
    <select name="size[]" class="form-input" required onchange="calcTotal()">
      <option value="">Size</option>${sizeOptions}
    </select>
    <input type="number" name="quantity[]" class="form-input qty-input"
           placeholder="Qty" min="1" max="100" required value="1" oninput="calcTotal()">
    <button type="button" class="remove-row-btn" onclick="removeRow(this)" title="Remove">×</button>
  `;
  container.appendChild(row);
  calcTotal();
}

function addToOrder(productName) {
  // Find existing row with that product, or add new one
  const selects = document.querySelectorAll('select[name="product_name[]"]');
  let added = false;
  selects.forEach(sel => {
    if (sel.value === productName) { added = true; }
  });
  if (!added) {
    addOrderRow();
    const newSelects = document.querySelectorAll('select[name="product_name[]"]');
    const last = newSelects[newSelects.length - 1];
    last.value = productName;
  }
  document.querySelector('.order-panel').scrollIntoView({ behavior: 'smooth' });
  calcTotal();
}

function removeRow(btn) {
  const rows = document.querySelectorAll('.order-item-row');
  if (rows.length > 1) {
    btn.closest('.order-item-row').remove();
    calcTotal();
  }
}

function calcTotal() {
  let total = 0;
  const rows = document.querySelectorAll('.order-item-row');
  rows.forEach(row => {
    const product = row.querySelector('select[name="product_name[]"]').value;
    const size    = row.querySelector('select[name="size[]"]').value;
    const qty     = parseInt(row.querySelector('.qty-input').value) || 0;
    if (product && size && priceMap[product] && priceMap[product][size]) {
      total += priceMap[product][size] * qty;
    }
  });
  document.getElementById('total-display').textContent = '₱' + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

// Attach listeners to initial row
document.querySelectorAll('.order-item-row select, .order-item-row input').forEach(el => {
  el.addEventListener('change', calcTotal);
  el.addEventListener('input', calcTotal);
});
</script>

</body>
</html>
