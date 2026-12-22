<?php
session_start();

// ✅ Session and role check
if (!isset($_SESSION['loggedin'])) {
    header('Location: loginpage.php');
    exit;
}
if (!in_array($_SESSION['role'], ['owner', 'staff'])) {
    header('Location: errors/access_denied.php');
    exit;
}

// 📦 CSV Export
if (isset($_POST['export_inventory'])) {
    include 'db.php';
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename=inventory_report.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Product Name', 'Size', 'Quantity', 'Date Received', 'Expiration Date']);
    $exportInventory = mysqli_query($conn, "SELECT * FROM inventory");
    while ($row = mysqli_fetch_assoc($exportInventory)) {
        fputcsv($output, $row);
    }
    fclose($output);
    exit;
}
?>


<html lang="en" >
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inventory — Kapé Bella</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="./style.css">
  <style>
    /* ── GLOBAL RESETS ── */
    * { box-sizing: border-box; }
    html, body {
      margin: 0;
      padding: 0;
      background-color: #2C1810;
      background-image:
        radial-gradient(ellipse at 15% 0%, rgba(196,133,74,0.12) 0%, transparent 50%),
        radial-gradient(ellipse at 85% 100%, rgba(126,82,78,0.18) 0%, transparent 50%);
      color: #F5ECD7;
      font-family: 'Be Vietnam Pro', sans-serif;
    }

    /* Fix old style.css .app padding that creates the visible gap/white area */
    .app {
      background-color: transparent !important;
      padding: 0 !important;
      min-height: 100vh !important;
      min-width: 100vw !important;
      display: flex !important;
      flex-direction: column !important;
    }

    /* ── HEADER ── */
    .app-header {
      display: flex;
      align-items: center;
      gap: 20px;
      padding: 12px 28px;
      background: rgba(44,24,16,0.92);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(196,133,74,0.22);
      position: sticky;
      top: 0;
      z-index: 200;
      margin-top: 0;
    }

    /* ── LOGO — wider, square, full image visible ── */
    .app-header-logo { display: flex; align-items: center; gap: 12px; }
    .logo { border-bottom: none; padding: 0; }
    .logo-icon { width: auto; height: auto; padding: 0; display: block; }
    .logo-icon img {
      height: 54px;
      width: 80px;           /* wider than tall so the full horizontal logo shows */
      object-fit: cover;
      object-position: center;
      border-radius: 8px;
      border: 2px solid #C4854A;
      display: block;
    }

    /* Hide old tabs div, replace with plain title */
    .tabs { display: none; }
    .page-title-inject {
      font-family: 'Playfair Display', serif;
      font-size: 1.35rem;
      font-weight: 700;
      color: #F5ECD7;
	  position: absolute;
	  left: 50%;
transform: translateX(-50%);
white-space: nowrap;
pointer-events: none;
    }

    /* Hide old icon buttons */
    .app-header-actions { display: none; }

    /* User info on right */
    .hdr-user-info {
      margin-left: auto;
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 0.76rem;
      color: rgba(245,236,215,0.6);
    }
    .hdr-user-info strong { color: #C4854A; }
    .role-badge-hdr {
      font-size: 0.6rem;
      padding: 2px 7px;
      border-radius: 20px;
      background: rgba(196,133,74,0.15);
      color: #C4854A;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      font-weight: 600;
    }

    /* ── SIDEBAR ── */
    .app-body { display: flex; min-height: calc(100vh - 74px); }
    .app-body-navigation {
      width: 200px;
      flex-shrink: 0;
      background: rgba(22, 10, 5, 0.82) !important;
      backdrop-filter: blur(16px);
      -webkit-backdrop-filter: blur(16px);
      border-right: 1px solid rgba(196,133,74,0.2);
      background-image: none !important;
      display: flex;
      flex-direction: column;
      padding: 28px 0 24px;
      min-height: calc(100vh - 74px);
    }
    .app-body-navigation::before { display: none !important; }

    /* Section label */
    .nav-section-label {
      font-size: 0.6rem;
      font-weight: 700;
      letter-spacing: 0.22em;
      text-transform: uppercase;
      color: rgba(196,133,74,0.4);
      padding: 0 16px;
      margin-bottom: 10px;
    }

    /* Nav links */
    .navigation {
      display: flex;
      flex-direction: column;
      padding: 0 10px;
      gap: 3px;
    }
    .navigation a {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 11px 13px;
      border-radius: 10px;
      color: rgba(245,236,215,0.48);
      font-size: 0.88rem;        /* bigger than before */
      font-weight: 500;
      text-decoration: none;
      position: relative;
      overflow: hidden;
      /* smooth slide + fade transition */
      transition: color 0.22s ease, background 0.22s ease, transform 0.2s ease;
    }

    /* Shimmer overlay on hover */
    .navigation a::after {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(90deg, transparent 0%, rgba(196,133,74,0.07) 50%, transparent 100%);
      opacity: 0;
      transition: opacity 0.3s ease;
      border-radius: 10px;
    }
    .navigation a:hover::after { opacity: 1; }

    .navigation a i {
      font-size: 1.2em;
      flex-shrink: 0;
      opacity: 0.7;
      transition: opacity 0.22s, transform 0.22s;
    }
    .navigation a span { flex: 1; }

    /* Hover */
    .navigation a:hover {
      color: #F5ECD7;
      background: rgba(196,133,74,0.1);
      transform: translateX(4px);
    }
    .navigation a:hover i { opacity: 1; transform: scale(1.1); }

    /* Active — left accent bar + gradient bg */
    .navigation a.active {
      color: #C4854A;
      font-weight: 700;
      background: linear-gradient(90deg, rgba(196,133,74,0.2), rgba(196,133,74,0.05));
      transform: none;
    }
    .navigation a.active i { opacity: 1; }
    .navigation a.active::before {
      content: '';
      position: absolute;
      left: 0; top: 18%; height: 64%;
      width: 3px;
      background: linear-gradient(180deg, #C4854A, rgba(196,133,74,0.4));
      border-radius: 0 3px 3px 0;
    }

    /* View Kiosk — special italic caramel */
    .navigation a.nav-kiosk {
      color: rgba(196,133,74,0.48);
      font-style: italic;
      font-size: 0.84rem;
    }
    .navigation a.nav-kiosk:hover {
      color: #C4854A;
      background: rgba(196,133,74,0.09);
      font-style: italic;
    }

    /* Logout — red tint */
    .navigation a[href="logout.php"] { color: rgba(240,128,128,0.42); }
    .navigation a[href="logout.php"]:hover {
      color: #f08080;
      background: rgba(200,80,80,0.1);
    }

    /* Divider */
    .nav-divider {
      height: 1px;
      background: linear-gradient(90deg, transparent, rgba(196,133,74,0.28), transparent);
      margin: 12px 10px;
    }

    /* Footer */
    .footer {
      margin-top: auto;
      padding: 16px 16px 0;
      border-top: 1px solid rgba(196,133,74,0.12);
    }
    .footer h1 {
      font-family: 'Playfair Display', serif;
      font-size: 0.85rem;
      color: rgba(245,236,215,0.32);
      font-weight: 700;
      display: flex;
      align-items: flex-start;
      gap: 2px;
      line-height: 1.2;
    }
    .footer h1 small { font-size: 0.55em; margin-top: 2px; }
    .footer div {
      border-top: none;
      margin-top: 5px;
      padding-top: 0;
      font-size: 0.65rem;
      color: rgba(245,236,215,0.18);
      line-height: 1.6;
    }

    /* ── MAIN CONTENT AREA ── */
    .app-body-main-content {
      flex: 1;
      padding: 26px 30px 60px;
      overflow-x: auto;
      /* Keep the background image but darken the overlay */
      background: url("background.jpg") no-repeat center center;
      background-size: cover;
      position: relative;
    }
    .app-body-main-content::before {
      content: "";
      position: absolute;
      inset: 0;
      background: rgba(20, 12, 8, 0.72);  /* darker than before */
      backdrop-filter: blur(3px) saturate(40%);
      z-index: 0;
    }
    /* push all children above the overlay */
    .app-body-main-content > * { position: relative; z-index: 1; }

    /* ── SECTION HEADINGS ── */
    .service-section-title h2,
    .transfer-section h2,
    .add-product-section h3 {
      font-family: 'Playfair Display', serif;
      font-size: 1.05rem;
      font-weight: 700;
      color: #F5ECD7;
      text-shadow: 0 1px 4px rgba(0,0,0,0.5);
      margin-bottom: 14px;
      padding-bottom: 10px;
      border-bottom: 1px solid rgba(196,133,74,0.2);
    }

    /* ── PANELS / CARDS ── */
    .service-section-title,
    .transfer-section,
    .add-product-section {
      background: linear-gradient(145deg, rgba(126,82,78,0.22), rgba(20,10,6,0.65));
      border: 1px solid rgba(196,133,74,0.2);
      border-radius: 12px;
      padding: 20px 22px;
      margin-bottom: 20px;
    }

    /* ── FORM CONTROLS ── */
    .service-section-title select,
    .service-section-title input[type="number"],
    .service-section-title input[type="date"] {
      background: rgba(30,14,8,0.75) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important;
      border-radius: 7px !important;
      padding: 9px 12px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      text-shadow: none !important;
      font-weight: 500 !important;
      -webkit-appearance: none;
    }
    .service-section-title select option { background: #2C1810; }

    /* ── INVENTORY FORM — all inputs use kb-input, button aligned ── */
    .inventory-form { display: flex; flex-wrap: wrap; gap: 13px; align-items: flex-end; }
    .inventory-form .form-group { flex: 1; min-width: 120px; margin-bottom: 0; display: flex; flex-direction: column; gap: 5px; }
    .inventory-form label, .aog-label {
      display: block;
      font-size: 0.67rem;
      font-weight: 600;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: #C4854A;
      margin-bottom: 0;
      text-shadow: none;
    }

    /* Shared input style — used across all forms */
    .kb-input {
      background: rgba(30,14,8,0.75) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important;
      border-radius: 7px !important;
      padding: 9px 12px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-size: 0.84rem !important;
      font-weight: 500 !important;
      text-shadow: none !important;
      -webkit-appearance: none;
      width: 100%;
      display: block;
      outline: none;
      transition: border-color 0.2s, box-shadow 0.2s;
    }
    .kb-input:focus {
      border-color: #C4854A !important;
      box-shadow: 0 0 0 3px rgba(196,133,74,0.1) !important;
    }
    .kb-input option { background: #2C1810; color: #F5ECD7; }
    input[type="date"].kb-input::-webkit-calendar-picker-indicator { filter: invert(0.7); }

    /* ── ADD STOCK BUTTON ── */
    .kb-btn-primary-add {
      background: linear-gradient(135deg, #C4854A, #a8612e) !important;
      color: #2C1810 !important;
      border: none !important;
      border-radius: 7px !important;
      padding: 10px 20px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 700 !important;
      font-size: 0.82rem !important;
      cursor: pointer !important;
      text-shadow: none !important;
      transition: opacity 0.18s !important;
      box-shadow: 0 3px 9px rgba(196,133,74,0.22) !important;
      white-space: nowrap !important;
    }
    .kb-btn-primary-add:hover { opacity: 0.88 !important; }

    /* ── REMOVE INVENTORY BUTTON in table ── */
    .kb-btn-remove-inv {
      background: rgba(200,80,80,0.12) !important;
      color: #f08080 !important;
      border: 1px solid rgba(200,80,80,0.28) !important;
      border-radius: 6px !important;
      padding: 5px 12px !important;
      font-size: 0.75rem !important;
      font-weight: 600 !important;
      cursor: pointer !important;
      text-shadow: none !important;
      transition: background 0.18s !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
    }
    .kb-btn-remove-inv:hover { background: rgba(200,80,80,0.25) !important; }

    /* ── EXPORT BUTTON ── */
    .export-form { margin-top: 14px; }
    .export-form button {
      background: linear-gradient(135deg, #C4854A, #a8612e) !important;
      color: #2C1810 !important; border: none !important; border-radius: 7px !important;
      padding: 9px 18px !important; font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 700 !important; font-size: 0.81rem !important;
      cursor: pointer !important; text-shadow: none !important;
      transition: opacity 0.18s !important;
    }
    .export-form button:hover { opacity: 0.87 !important; }

    /* ── REFRESH BUTTON ── */
    .refresh-btn {
      background: transparent !important;
      color: rgba(245,236,215,0.55) !important;
      border: 1px solid rgba(245,236,215,0.18) !important;
      border-radius: 7px !important;
      padding: 5px 13px !important;
      font-size: 0.76rem !important;
      cursor: pointer !important;
      transition: color 0.18s, border-color 0.18s !important;
      position: static !important; margin: 0 !important;
      text-shadow: none !important;
    }
    .refresh-btn:hover { color: #F5ECD7 !important; border-color: rgba(245,236,215,0.35) !important; }

    /* ── MANAGE PRODUCTS / SIZES BUTTONS ── */
    .add-product-section h3 {
      font-family: 'Playfair Display', serif;
      font-size: 1.05rem; font-weight: 700; color: #F5ECD7;
      margin-bottom: 16px; padding-bottom: 10px;
      border-bottom: 1px solid rgba(196,133,74,0.2);
      text-shadow: 0 1px 4px rgba(0,0,0,0.5);
    }
    .add-product-section button[name="add_product"],
    .add-product-section button[name="add_size"] {
      background: rgba(196,133,74,0.15) !important;
      color: #C4854A !important;
      border: 1px solid rgba(196,133,74,0.3) !important;
      border-radius: 7px !important;
      padding: 9px 16px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 600 !important; font-size: 0.81rem !important;
      cursor: pointer !important; text-shadow: none !important;
      transition: background 0.18s !important; align-self: flex-end;
    }
    .add-product-section button[name="add_product"]:hover,
    .add-product-section button[name="add_size"]:hover { background: rgba(196,133,74,0.28) !important; }

    /* manage section form layout */
    .manage-form { display: flex; gap: 10px; align-items: flex-end; min-width: 200px; }
    .manage-form .manage-input-wrap { display: flex; flex-direction: column; gap: 5px; min-width: 180px; max-width: 280px; }
    .add-product-section { display: flex; flex-wrap: wrap; gap: 20px; flex-direction: column; }
    .add-product-section .manage-forms-row { display: flex; flex-wrap: wrap; gap: 24px; }

    /* ── TABLE — darker rows + visible column and row borders ── */
    .scroll-table {
      max-height: 340px;
      overflow-y: auto;
      border: 1px solid rgba(196,133,74,0.28);
      border-radius: 10px;
      overflow: hidden;
      overflow-y: auto;
      margin-bottom: 14px;
    }
    .scroll-table::-webkit-scrollbar { width: 4px; }
    .scroll-table::-webkit-scrollbar-thumb { background: #7E524E; border-radius: 10px; }

    .transfer-section table {
      background: rgba(18, 8, 4, 0.88) !important;
      font-size: 0.81rem !important;
      color: #F5ECD7 !important;
      white-space: normal !important;
      border-collapse: collapse !important;
      width: 100% !important;
    }
    /* Header cells — column dividers visible */
    .transfer-section table th {
      background: rgba(10, 4, 2, 0.95) !important;
      color: #C4854A !important;
      font-size: 0.66rem !important;
      letter-spacing: 0.11em !important;
      text-transform: uppercase !important;
      padding: 11px 14px !important;
      border-bottom: 2px solid rgba(196,133,74,0.35) !important;
      border-right: 1px solid rgba(196,133,74,0.18) !important;
      font-weight: 600 !important;
    }
    .transfer-section table th:last-child { border-right: none !important; }

    /* Body cells — both row AND column lines visible */
    .transfer-section table td {
      padding: 10px 14px !important;
      border-bottom: 1px solid rgba(196,133,74,0.14) !important;
      border-right: 1px solid rgba(196,133,74,0.1) !important;
      color: #F5ECD7 !important;
      vertical-align: middle !important;
    }
    .transfer-section table td:last-child { border-right: none !important; }
    .transfer-section table tr:last-child td { border-bottom: none !important; }
    .transfer-section table tr:hover td {
      background: rgba(196,133,74,0.08) !important;
    }
    /* ── ROW STATUS — 3 states ── */

    /* Section header row (title + refresh) */
    .transfer-section-header {
      display: flex; align-items: center;
      justify-content: space-between;
      margin-bottom: 12px; width: 100%; padding-bottom: 0;
    }
    .container { position: static; }

    /* Expiring soon — yellow */
    .transfer-section table tr.row-expiring td { color: #ffc55a !important; }
    .transfer-section table tr.row-expiring { background: rgba(255,180,0,0.07) !important; }

    /* Expired — red-orange, distinct from lowstock */
    .transfer-section table tr.row-expired td { color: #ff8c69 !important; }
    .transfer-section table tr.row-expired { background: rgba(255,100,50,0.09) !important; }

    /* Critical stock — red */
    .transfer-section table tr.row-lowstock td { color: #f08080 !important; }
    .transfer-section table tr.row-lowstock { background: rgba(200,80,80,0.09) !important; }

    /* Expired + lowstock — deepest red */
    .transfer-section table tr.row-expired.row-lowstock td { color: #ff6b6b !important; }
    .transfer-section table tr.row-expired.row-lowstock { background: rgba(200,50,50,0.14) !important; }

    /* ── STATUS BADGE chips on expiration cell ── */
    .status-badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 20px;
      font-size: 0.68rem;
      font-weight: 600;
      margin-left: 6px;
      white-space: nowrap;
      vertical-align: middle;
    }
    .badge-expiring {
      background: rgba(255,180,0,0.15);
      color: #ffc55a;
      border: 1px solid rgba(255,180,0,0.3);
    }
    .badge-expired {
      background: rgba(255,100,50,0.15);
      color: #ff8c69;
      border: 1px solid rgba(255,100,50,0.35);
    }

    /* ── LEGEND ── */
    .legend-box {
      display: flex;
      gap: 18px;
      margin: 8px 0 14px;
      font-size: 0.73rem;
      color: rgba(245,236,215,0.55);
      font-weight: 500;
      flex-wrap: wrap;
    }
    .legend-box p { margin: 0; display: flex; align-items: center; gap: 6px; }
    .legend-dot {
      width: 9px; height: 9px;
      border-radius: 50%;
      display: inline-block;
      flex-shrink: 0;
    }
    .ld-expiring  { background: #ffc55a; }
    .ld-expired   { background: #ff8c69; }
    .ld-lowstock  { background: #f08080; }

    /* ── MANAGE PRODUCTS/SIZES SECTION ── */
    .add-product-section label {
      font-size: 0.67rem !important;
      font-weight: 600 !important;
      letter-spacing: 0.1em !important;
      text-transform: uppercase !important;
      color: #C4854A !important;
      text-shadow: none !important;
    }
    .add-product-section input[type="text"] {
      background: rgba(30,14,8,0.75) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important;
      border-radius: 7px !important;
      padding: 9px 12px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      text-shadow: none !important;
      font-weight: 400 !important;
    }
  </style>
</head>
<body>
<div class="app">
	<header class="app-header">
		<div class="app-header-logo">
			<div class="logo">
				<span class="logo-icon">
					<img src="kapebellalogosystem.png" alt="Kapé Bella">
				</span>
			</div>
			<div>
				<div style="font-family:'Playfair Display',serif;font-size:1.05rem;font-weight:700;color:#F5ECD7;line-height:1">Kapé Bella</div>
				<div style="font-size:0.62rem;color:#C4854A;letter-spacing:0.12em;text-transform:uppercase">Concentrated Coffee Blends</div>
			</div>
		</div>
		<span class="page-title-inject">Inventory</span>
		<div class="hdr-user-info">
			Signed in as <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong>
			<span class="role-badge-hdr"><?php echo $_SESSION['role']; ?></span>
		</div>
	</header>
	<div class="app-body">
		<div class="app-body-navigation">
			<div class="nav-section-label">Navigation</div>
			<nav class="navigation">
				<a href="index.php" class="active">
					<i class="ph-browsers"></i>
					<span>Inventory</span>
				</a>
				<a href="orders.php">
					<i class="ph-check-square"></i>
					<span>Customer Orders</span>
				</a>
				<a href="sales.php">
					<i class="ph-file-text"></i>
					<span>Sales</span>
				</a>
				<div class="nav-divider"></div>
				<a href="kiosk.php" target="_blank" class="nav-kiosk">
					<i class="ph-storefront"></i>
					<span>View Kiosk</span>
				</a>
				<a href="logout.php">
					<i class="ph-sign-out"></i>
					<span>Logout</span>
				</a>
			</nav>
			<footer class="footer">
				<h1>Kapé Bella<small>©</small></h1>
				<div>
					Web-Based Sales &amp;<br>Inventory System
				</div>
			</footer>
		</div>
		
    <div class="app-body-main-content">
      <section class="service-section-title">
<h2>Add Stock</h2>
        <div class="tiles-space">
          <form method="POST" action="index.php" class="inventory-form">
            <div class="form-group">
              <label>Product Name</label>
              <select name="product_name" required class="kb-input">
                <option value="">Select Product</option>
                <?php
                  include 'db.php';
                  $products = mysqli_query($conn, "SELECT * FROM products ORDER BY product_name ASC");
                  while ($prod = mysqli_fetch_assoc($products)) {
                      echo "<option value='{$prod['product_name']}'>{$prod['product_name']}</option>";
                  }
                ?>
              </select>
            </div>
            <div class="form-group">
  <label>Size</label>
  <select name="size" required class="kb-input">
    <option value="">Select Size</option>
    <?php
      include 'db.php'; // ensure this is already included above
      $sizes = mysqli_query($conn, "SELECT * FROM sizes ORDER BY size_label ASC");
      while ($s = mysqli_fetch_assoc($sizes)) {
        echo "<option value='{$s['size_label']}'>{$s['size_label']}</option>";
      }
    ?>
  </select>
</div>
            <div class="form-group">
              <label>Quantity</label>
              <input type="number" name="quantity" required class="kb-input">
            </div>
            <div class="form-group">
<label>Date Received</label>
<input 
  type="date" 
  name="date_received" 
  id="date_received" 
  readonly 
  required 
  class="kb-input">
 </div>
            <div class="form-group" style="align-self:flex-end;margin-bottom:0">
              <button type="submit" name="add_inventory" class="kb-btn-primary-add">+ Add Stock</button>
            </div>
          </form>
        </div>
      </section>
	  
      <section class="transfer-section">
        <div class="transfer-section-header">
          <h2>Current Inventory</h2>
          <div class="container">
            <form method="GET" action="index.php">
              <button type="submit" class="refresh-btn">↻ Refresh</button>
            </form>
          </div>
        </div>
				
<div class="scroll-table" style="max-height:340px;overflow-y:auto;overflow-x:auto;margin-bottom:14px;">
          <table>
            <thead>
              <tr>
                <th>Inventory Code</th>
                <th>Product</th>
                <th>Size</th>
                <th>Quantity</th>
                <th>Date Received</th>
                <th>Expiration Date</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
<?php
$today   = date('Y-m-d');
$inventory = mysqli_query($conn, "SELECT * FROM inventory ORDER BY expiration_date ASC");
while ($row = mysqli_fetch_assoc($inventory)) {
    $daysLeft   = (strtotime($row['expiration_date']) - strtotime($today)) / 86400;
    $isExpired  = $daysLeft < 0;
    $isExpiring = !$isExpired && $daysLeft <= 3;
    $isLowStock = $row['quantity'] <= 5;

    // Priority: expired > low stock > expiring (can combine expired+lowstock)
    $classes = [];
    if ($isExpired)  $classes[] = 'row-expired';
    if ($isLowStock) $classes[] = 'row-lowstock';
    if ($isExpiring) $classes[] = 'row-expiring';
    $rowClass = !empty($classes) ? 'class="' . implode(' ', $classes) . '"' : '';

    echo "<tr $rowClass>";
    echo "<td>" . htmlspecialchars($row['inventory_code']) . "</td>";
    echo "<td>" . htmlspecialchars($row['product_name']) . "</td>";
    echo "<td>" . htmlspecialchars($row['size']) . "</td>";

    // Quantity cell
    if ($isLowStock) {
        echo "<td>{$row['quantity']} <span style='color:#f08080'>⚠</span></td>";
    } else {
        echo "<td>{$row['quantity']}</td>";
    }

    echo "<td>" . htmlspecialchars($row['date_received']) . "</td>";

    // Expiration cell — show badge if expired or expiring soon
    if ($isExpired) {
        echo "<td>" . htmlspecialchars($row['expiration_date']) . " <span class='status-badge badge-expired'>🚨 Expired — Remove Now</span></td>";
    } elseif ($isExpiring) {
        $daysRound = max(0, ceil($daysLeft));
        $dayLabel  = $daysRound === 0 ? 'Today!' : ($daysRound === 1 ? 'Tomorrow' : "in {$daysRound} days");
        echo "<td>" . htmlspecialchars($row['expiration_date']) . " <span class='status-badge badge-expiring'>⏰ Expires " . htmlspecialchars($dayLabel) . "</span></td>";
    } else {
        echo "<td>" . htmlspecialchars($row['expiration_date']) . "</td>";
    }

    echo "<td>
        <form method='POST' action='index.php' onsubmit=\"return confirm('Are you sure you want to remove this item?');\" style='margin:0'>
            <input type='hidden' name='delete_id' value='{$row['id']}'>
            <button type='submit' name='remove_inventory' class='kb-btn-remove-inv'>Remove</button>
        </form>
    </td>";
    echo "</tr>";
}
?>
    </tbody>
</table>
</div>
			<!-- Legend -->
				<div class="legend-box">
					<p><span class="legend-dot ld-expiring"></span> Expiring within 3 days</p>
					<p><span class="legend-dot ld-expired"></span> Already Expired — Remove Now</p>
					<p><span class="legend-dot ld-lowstock"></span> Critical Stock Level (5 or below)</p>
				</div>
<?php if ($_SESSION['role'] === 'owner'): ?>
<form method="POST" action="index.php" class="export-form">
  <button type="submit" name="export_inventory">Generate Inventory Report (CSV)</button>
</form>
 <?php endif; ?>
<?php
        if (isset($_POST['add_inventory'])) {
            // Input validation & sanitization
            $product  = htmlspecialchars(trim($_POST['product_name']));
            $size     = htmlspecialchars(trim($_POST['size']));
            $qty      = (int) $_POST['quantity'];
            $received = trim($_POST['date_received']);
            // Validate date format
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $received)) { $received = date('Y-m-d'); }
            $expDate  = date('Y-m-d', strtotime($received . ' + 21 days'));

            // Check if entry exists — prepared statement
            $stmt_check = $conn->prepare("SELECT id, quantity FROM inventory WHERE product_name = ? AND size = ? AND date_received = ?");
            $stmt_check->bind_param("sss", $product, $size, $received);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();

            if ($res_check->num_rows > 0) {
                // Entry exists: update quantity
                $existing = $res_check->fetch_assoc();
                $newQty = $existing['quantity'] + $qty;
                $existId = $existing['id'];
                $stmt_upd = $conn->prepare("UPDATE inventory SET quantity = ? WHERE id = ?");
                $stmt_upd->bind_param("ii", $newQty, $existId);
                $stmt_upd->execute();
                $stmt_upd->close();
            } else {
                // Insert new row
                $stmt_ins = $conn->prepare("INSERT INTO inventory (product_name, size, quantity, date_received, expiration_date) VALUES (?, ?, ?, ?, ?)");
                $stmt_ins->bind_param("ssiss", $product, $size, $qty, $received, $expDate);
                $stmt_ins->execute();
                $last_id = $conn->insert_id;
                $stmt_ins->close();
                // Generate inventory_code
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $product), 0, 3));
                $code   = "INV_" . $prefix . "_" . str_pad($last_id, 3, "0", STR_PAD_LEFT);
                $stmt_code = $conn->prepare("UPDATE inventory SET inventory_code = ? WHERE id = ?");
                $stmt_code->bind_param("si", $code, $last_id);
                $stmt_code->execute();
                $stmt_code->close();
            }
            $stmt_check->close();
}

        if (isset($_POST['export_inventory'])) {
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment;filename=inventory_report.csv');
            $output = fopen('php://output', 'w');
            fputcsv($output, ['ID', 'Product Name', 'Size', 'Quantity', 'Date Received', 'Expiration Date']);
            $exportInventory = mysqli_query($conn, "SELECT * FROM inventory");
            while ($row = mysqli_fetch_assoc($exportInventory)) {
                fputcsv($output, $row);
            }
            fclose($output);
            exit;
}

		
		if (isset($_POST['remove_inventory'])) {
			include 'db.php';
			$delete_id = $_POST['delete_id'];

			$delete_query = "DELETE FROM inventory WHERE id = ?";
			$stmt = mysqli_prepare($conn, $delete_query);
			mysqli_stmt_bind_param($stmt, "i", $delete_id);
			mysqli_stmt_execute($stmt);

			mysqli_stmt_close($stmt);
}
		
        // Add New Product and size
        if (isset($_POST['add_product'])) {
            $newProduct = htmlspecialchars(trim($_POST['new_product']));
            if (!empty($newProduct)) {
                $stmt_cp = $conn->prepare("SELECT id FROM products WHERE product_name = ?");
                $stmt_cp->bind_param("s", $newProduct);
                $stmt_cp->execute();
                if ($stmt_cp->get_result()->num_rows === 0) {
                    $stmt_ip = $conn->prepare("INSERT INTO products (product_name) VALUES (?)");
                    $stmt_ip->bind_param("s", $newProduct);
                    $stmt_ip->execute();
                    $stmt_ip->close();
                }
                $stmt_cp->close();
            }
        }

        if (isset($_POST['add_size'])) {
            $newSize = htmlspecialchars(trim($_POST['new_size']));
            if (!empty($newSize)) {
                $stmt_cs = $conn->prepare("SELECT id FROM sizes WHERE size_label = ?");
                $stmt_cs->bind_param("s", $newSize);
                $stmt_cs->execute();
                if ($stmt_cs->get_result()->num_rows === 0) {
                    $stmt_is = $conn->prepare("INSERT INTO sizes (size_label) VALUES (?)");
                    $stmt_is->bind_param("s", $newSize);
                    $stmt_is->execute();
                    $stmt_is->close();
                }
                $stmt_cs->close();
            }
        }
?>
			</section>
			
    <section class="add-product-section">
<?php if ($_SESSION['role'] === 'owner'): ?>
<h3>Manage Products &amp; Sizes</h3>
<div class="manage-forms-row">
  <form method="POST" action="index.php" class="manage-form">
    <div class="manage-input-wrap">
      <label class="aog-label">New Product Name</label>
      <input type="text" name="new_product" required class="kb-input" placeholder="e.g. Matcha Latte">
    </div>
    <button type="submit" name="add_product">Add Product</button>
  </form>
  <form method="POST" action="index.php" class="manage-form">
    <div class="manage-input-wrap">
      <label class="aog-label">New Size Label</label>
      <input type="text" name="new_size" required class="kb-input" placeholder="e.g. 500ml (10c)">
    </div>
    <button type="submit" name="add_size">Add Size</button>
  </form>
</div>
<?php endif; ?>
</section>
		</div>
	</div>
</div>


<!-- partial -->	
  <script src='https://unpkg.com/phosphor-icons'></script>
  <script>
document.querySelectorAll("th").forEach((header, index) => {
    header.addEventListener("click", () => {
        const table = header.closest("table");
        const tbody = table.querySelector("tbody");
        const rows = Array.from(tbody.querySelectorAll("tr"));
        const sortedRows = rows.sort((a, b) => {
            const cellA = a.children[index].innerText;
            const cellB = b.children[index].innerText;
            return cellA.localeCompare(cellB, undefined, { numeric: true });
        });
        rows.forEach(row => tbody.removeChild(row));
        sortedRows.forEach(row => tbody.appendChild(row));
    });
});
</script>
<script>
  window.addEventListener('DOMContentLoaded', () => {
    const today = new Date().toISOString().split('T')[0];
    const dateInput = document.getElementById('date_received');
    dateInput.value = today;
    dateInput.min = today;
  });
</script>
<script src="js/idle.js"></script>
</body>
</html>
