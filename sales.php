<?php
session_start();

if (!isset($_SESSION['loggedin'])) {
    header('Location: loginpage.php');
    exit;
}

if (!in_array($_SESSION['role'], ['owner', 'accountant'])) {
    header('Location: errors/access_denied3.php'); 
    exit;
}

include 'db.php';

if (isset($_POST['export_sales'])) {
    include 'db.php';

    // Get date range from filter
    $from = $_POST['from'] ?? date('Y-m-01');
    $to = $_POST['to'] ?? date('Y-m-d');
    $range = $_POST['range'] ?? 'monthly';

    // Determine chartFrom/chartTo based on selected range
    $chartFrom = match ($range) {
        'weekly' => date('Y-m-d', strtotime('last monday')),
        'quarterly' => date('Y') . '-' . str_pad((floor((date('n') - 1) / 3) * 3 + 1), 2, '0', STR_PAD_LEFT) . '-01',
        'yearly' => date('Y-01-01'),
        default => date('Y-m-01')
    };
    $chartTo = date('Y-m-d');

    // Main query using the actual from/to filter
    $query = mysqli_query($conn, "
        SELECT 
            o.customer_name,
            o.order_date,
            o.order_no,
            oi.product_name,
            oi.size,
            oi.quantity,
            oi.amount,
            o.total_amount,
            o.payment_status,
            o.payment_method
        FROM orders o
        JOIN order_items oi ON o.order_no = oi.order_no
        WHERE o.payment_status = 'Paid'
        AND o.order_date BETWEEN '$from' AND '$to'
        ORDER BY o.order_date DESC
    ");

    if ($query && mysqli_num_rows($query) > 0) {
        // Clear any existing output before setting headers
        ob_clean();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment;filename=sales_report.csv');
		echo "\xEF\xBB\xBF"; // UTF-8 BOM

        $out = fopen('php://output', 'w');

        // Collect rows for further breakdown
        $records = [];

        // 1. Sales Records
        fputcsv($out, ['Sales Records']);
        fputcsv($out, ['Customer', 'Product', 'Size', 'Qty', 'Unit Price', 'Total', 'Date', 'Payment Method']);
        while ($row = mysqli_fetch_assoc($query)) {
            $records[] = $row;
            fputcsv($out, [
                $row['customer_name'],
                $row['product_name'],
                $row['size'],
                $row['quantity'],
                number_format($row['amount'] / $row['quantity'], 2),
                number_format($row['amount'], 2),
                $row['order_date'],
                $row['payment_method']
            ]);
        }

        // 2. Sales Overtime
        fputcsv($out, []);
        fputcsv($out, ['Sales Overtime']);
        $salesTotal = array_sum(array_column($records, 'amount'));
        fputcsv($out, ['Range', 'Total Sales (₱)']);
        fputcsv($out, [ucfirst($range), number_format($salesTotal, 2)]);

        // 3. Product Breakdown
        fputcsv($out, []);
        fputcsv($out, ['Product Breakdown']);
        $productCounts = [];
        foreach ($records as $r) {
            $p = $r['product_name'];
            $productCounts[$p] = ($productCounts[$p] ?? 0) + $r['quantity'];
        }
        fputcsv($out, ['Product', 'Total Quantity Sold']);
        foreach ($productCounts as $product => $qty) {
            fputcsv($out, [$product, $qty]);
        }

        // 4. Sales Summary
        fputcsv($out, []);
        fputcsv($out, ['Sales Summary']);
        $summary = [];
        foreach ($records as $r) {
            $key = $r['product_name'] . ' - ' . $r['size'];
            if (!isset($summary[$key])) {
                $summary[$key] = ['qty' => 0, 'amount' => 0];
            }
            $summary[$key]['qty'] += $r['quantity'];
            $summary[$key]['amount'] += $r['amount'];
        }
        fputcsv($out, ['Product', 'Size', 'Total Quantity Sold', 'Total Sales Amount']);
        foreach ($summary as $key => $data) {
            [$product, $size] = explode(' - ', $key);
            fputcsv($out, [$product, $size, $data['qty'], number_format($data['amount'], 2)]);
        }

    fclose($out);
    exit;
} else {
    // Show browser alert if there's no data
    echo "<script>alert('No sales data available for export in this range.');</script>";
}
}


// ── FILTER LOGIC ──
// Default: show ALL paid sales (no date restriction) unless user applies a filter
$filterApplied = isset($_GET['from']) || isset($_GET['to']) || !empty($_GET['time_range']);

// Date range for sales records table
$from = isset($_GET['from']) && $_GET['from'] !== '' ? $_GET['from'] : '2000-01-01';
$to   = isset($_GET['to'])   && $_GET['to']   !== '' ? $_GET['to']   : date('Y-m-d');

// Time range for chart grouping
$range = isset($_GET['time_range']) && $_GET['time_range'] !== '' ? $_GET['time_range'] : 'all';

// Chart date window — depends on selected range
switch ($range) {
  case 'weekly':
    $chartFrom = date('Y-m-d', strtotime('monday this week'));
    $chartTo   = date('Y-m-d', strtotime('sunday this week'));
    break;
  case 'monthly':
    $chartFrom = date('Y-m-01');
    $chartTo   = date('Y-m-d');
    break;
  case 'quarterly':
    $month = (int)date('n');
    $quarterStartMonth = $month - ($month - 1) % 3;
    $chartFrom = date('Y') . '-' . str_pad($quarterStartMonth, 2, '0', STR_PAD_LEFT) . '-01';
    $chartTo   = date('Y-m-d');
    break;
  case 'yearly':
    $chartFrom = date('Y-01-01');
    $chartTo   = date('Y-12-31');
    break;
  case 'all':
  default:
    $chartFrom = $from;
    $chartTo   = $to;
}

// ==============================
// 1. Fetch All Paid Sales Records
// ==============================
$salesQuery = mysqli_query($conn, "
    SELECT 
        o.customer_name,
        o.order_date,
        o.order_no,
        oi.product_name,
        oi.size,
        oi.quantity,
        oi.amount,
        o.total_amount,
        o.payment_status,
        o.delivery_status,
        o.payment_method
    FROM orders o
    JOIN order_items oi ON o.order_no = oi.order_no
    WHERE o.order_date BETWEEN '$from' AND '$to'
      AND o.payment_status = 'Paid'
    ORDER BY o.order_date DESC
");

$salesData = [];
$totalSales = 0;
$productSales = [];     // For pie chart
$productCount = [];     // For best-seller calculation

while ($row = mysqli_fetch_assoc($salesQuery)) {
    $salesData[] = $row;
    $totalSales += $row['amount'];

    $product = $row['product_name'];
    if (!isset($productSales[$product])) $productSales[$product] = 0;
    if (!isset($productCount[$product])) $productCount[$product] = 0;

    $productSales[$product] += $row['amount'];
    $productCount[$product] += $row['quantity'];
}

// ==============================
// 2. Determine Best Seller
// ==============================
arsort($productCount);
$bestSeller = key($productCount);
$totalQuantitySold = array_sum($productCount);

// ==============================
// 3. Prepare Bar Chart Data
// ==============================
$groupFormat = match ($range) {
    'weekly'    => '%Y-%m-%d',
    'monthly'   => '%Y-%m-%d',
    'quarterly' => '%Y-%m',
    'yearly'    => '%Y-%m',
    'all'       => '%Y-%m',
    default     => '%Y-%m',
};

$barResult = mysqli_query($conn, "
    SELECT DATE_FORMAT(o.order_date, '$groupFormat') AS period, SUM(oi.amount) AS total
    FROM orders o
    JOIN order_items oi ON o.order_no = oi.order_no
    WHERE o.order_date BETWEEN '$chartFrom' AND '$chartTo'
      AND o.payment_status = 'Paid'
    GROUP BY period
    ORDER BY period ASC
");

$barChartLabels = [];
$barChartData = [];

while ($row = mysqli_fetch_assoc($barResult)) {
    $barChartLabels[] = $row['period'];
    $barChartData[] = round($row['total'], 2);
}

// ==============================
// 4. Prepare Pie Chart Data
// ==============================
$pieLabels = [];
$pieData = [];

$sql = "
    SELECT oi.product_name, SUM(oi.quantity) AS total_sold
    FROM orders o
    JOIN order_items oi ON o.order_no = oi.order_no
    WHERE o.payment_status = 'Paid'
      AND o.order_date BETWEEN '$from' AND '$to'
    GROUP BY oi.product_name
";

$result = mysqli_query($conn, $sql);

while ($row = mysqli_fetch_assoc($result)) {
    $pieLabels[] = $row['product_name'];
    $pieData[] = $row['total_sold'];
}


// ==============================
// 5. Summary Data for Cards
// ==============================
$summaryQuery = "
  SELECT 
    oi.product_name,
    oi.size,
    SUM(oi.quantity) AS total_quantity,
    SUM(oi.amount) AS total_sales
  FROM order_items oi
  JOIN orders o ON oi.order_no = o.order_no
  WHERE o.payment_status = 'Paid'
  GROUP BY oi.product_name, oi.size
  ORDER BY total_sales DESC
";

$summaryResult = mysqli_query($conn, $summaryQuery);

$summaryData = [];
while ($row = mysqli_fetch_assoc($summaryResult)) {
    $summaryData[] = $row;
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sales — Kapé Bella</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    /* ── GLOBAL ── */
    *, *::before, *::after { box-sizing: border-box; }
    html, body {
      margin: 0; padding: 0;
      background-color: #2C1810;
      background-image:
        radial-gradient(ellipse at 15% 0%, rgba(196,133,74,0.12) 0%, transparent 50%),
        radial-gradient(ellipse at 85% 100%, rgba(126,82,78,0.18) 0%, transparent 50%);
      color: #F5ECD7;
      font-family: 'Be Vietnam Pro', sans-serif;
    }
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
      display: flex; align-items: center; gap: 20px; padding: 12px 28px;
      background: rgba(44,24,16,0.92); backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(196,133,74,0.22);
      position: sticky; top: 0; z-index: 200; margin-top: 0;
    }
    .app-header-logo { display: flex; align-items: center; gap: 12px; }
    .logo { border-bottom: none; padding: 0; }
    .logo-icon { width: auto; height: auto; padding: 0; display: block; }
    .logo-icon img { height: 54px; width: 80px; object-fit: cover; object-position: center; border-radius: 8px; border: 2px solid #C4854A; display: block; }
    .tabs { display: none; }
    .page-title-inject { font-family: 'Playfair Display', serif; font-size: 1.35rem; font-weight: 700; color: #F5ECD7; position: absolute;
left: 50%;
transform: translateX(-50%);
white-space: nowrap;
pointer-events: none; }
    .app-header-actions { display: none; }
    .hdr-user-info { margin-left: auto; display: flex; align-items: center; gap: 8px; font-size: 0.76rem; color: rgba(245,236,215,0.6); }
    .hdr-user-info strong { color: #C4854A; }
    .role-badge-hdr { font-size: 0.6rem; padding: 2px 7px; border-radius: 20px; background: rgba(196,133,74,0.15); color: #C4854A; letter-spacing: 0.08em; text-transform: uppercase; font-weight: 600; }

    /* ── SIDEBAR ── */
    .app-body { display: flex; min-height: calc(100vh - 74px); }
    .app-body-navigation {
      width: 200px; flex-shrink: 0;
      background: rgba(22,10,5,0.82) !important;
      backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
      border-right: 1px solid rgba(196,133,74,0.2);
      background-image: none !important;
      display: flex; flex-direction: column; padding: 28px 0 24px;
      min-height: calc(100vh - 74px);
    }
    .app-body-navigation::before { display: none !important; }
    .nav-section-label { font-size: 0.6rem; font-weight: 700; letter-spacing: 0.22em; text-transform: uppercase; color: rgba(196,133,74,0.4); padding: 0 16px; margin-bottom: 10px; }
    .navigation { display: flex; flex-direction: column; padding: 0 10px; gap: 3px; }
    .navigation a {
      display: flex; align-items: center; gap: 11px; padding: 11px 13px;
      border-radius: 10px; color: rgba(245,236,215,0.48);
      font-size: 0.88rem; font-weight: 500; text-decoration: none;
      position: relative; overflow: hidden;
      transition: color 0.22s ease, background 0.22s ease, transform 0.2s ease;
    }
    .navigation a::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, transparent, rgba(196,133,74,0.07), transparent); opacity: 0; transition: opacity 0.3s ease; border-radius: 10px; }
    .navigation a:hover::after { opacity: 1; }
    .navigation a i { font-size: 1.2em; flex-shrink: 0; opacity: 0.7; transition: opacity 0.22s, transform 0.22s; }
    .navigation a span { flex: 1; }
    .navigation a:hover { color: #F5ECD7; background: rgba(196,133,74,0.1); transform: translateX(4px); }
    .navigation a:hover i { opacity: 1; transform: scale(1.1); }
    .navigation a.active { color: #C4854A; font-weight: 700; background: linear-gradient(90deg, rgba(196,133,74,0.2), rgba(196,133,74,0.05)); transform: none; }
    .navigation a.active i { opacity: 1; }
    .navigation a.active::before { content: ''; position: absolute; left: 0; top: 18%; height: 64%; width: 3px; background: linear-gradient(180deg, #C4854A, rgba(196,133,74,0.4)); border-radius: 0 3px 3px 0; }
    .navigation a.nav-kiosk { color: rgba(196,133,74,0.48); font-style: italic; font-size: 0.84rem; }
    .navigation a.nav-kiosk:hover { color: #C4854A; background: rgba(196,133,74,0.09); }
    .navigation a[href="logout.php"] { color: rgba(240,128,128,0.42); }
    .navigation a[href="logout.php"]:hover { color: #f08080; background: rgba(200,80,80,0.1); }
    .nav-divider { height: 1px; background: linear-gradient(90deg, transparent, rgba(196,133,74,0.28), transparent); margin: 12px 10px; }
    .footer { margin-top: auto; padding: 16px 16px 0; border-top: 1px solid rgba(196,133,74,0.12); }
    .footer h1 { font-family: 'Playfair Display', serif; font-size: 0.85rem; color: rgba(245,236,215,0.32); font-weight: 700; display: flex; align-items: flex-start; gap: 2px; line-height: 1.2; }
    .footer h1 small { font-size: 0.55em; margin-top: 2px; }
    .footer div { border-top: none; margin-top: 5px; padding-top: 0; font-size: 0.65rem; color: rgba(245,236,215,0.18); line-height: 1.6; }

    /* ── MAIN CONTENT ── */
    .app-body-main-content {
      flex: 1; padding: 26px 30px 60px; overflow-x: auto;
      background: url("background.jpg") no-repeat center center;
      background-size: cover; position: relative;
    }
    .app-body-main-content::before {
      content: ""; position: absolute; inset: 0;
      background: rgba(20,12,8,0.72);
      backdrop-filter: blur(3px) saturate(40%); z-index: 0;
    }
    .app-body-main-content > * { position: relative; z-index: 1; }

    /* ── PANELS ── */
    .kb-panel {
      background: linear-gradient(145deg, rgba(126,82,78,0.22), rgba(20,10,6,0.65));
      border: 1px solid rgba(196,133,74,0.2);
      border-radius: 12px; padding: 20px 22px; margin-bottom: 20px;
    }
    .kb-panel h2 {
      font-family: 'Playfair Display', serif; font-size: 1.05rem; font-weight: 700;
      color: #F5ECD7; margin-bottom: 14px; padding-bottom: 10px;
      border-bottom: 1px solid rgba(196,133,74,0.2);
      text-shadow: 0 1px 4px rgba(0,0,0,0.5);
    }
    .panel-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid rgba(196,133,74,0.2); }
    .panel-header h2 { margin: 0; padding: 0; border: none; }

    /* ── STAT CARDS ── */
    .stat-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 14px; margin-bottom: 22px; }
    .stat-card {
      background: linear-gradient(145deg, rgba(126,82,78,0.2), rgba(20,10,6,0.5));
      border: 1px solid rgba(196,133,74,0.18); border-radius: 10px; padding: 16px 18px;
    }
    .stat-card .sc-label { font-size: 0.64rem; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: #C4854A; margin-bottom: 8px; }
    .stat-card .sc-value { font-family: 'Playfair Display', serif; font-size: 1.5rem; font-weight: 700; color: #F5ECD7; line-height: 1; }
    .stat-card .sc-sub { font-size: 0.7rem; color: rgba(245,236,215,0.45); margin-top: 5px; }

    /* ── FILTER BAR ── */
    .filter-bar {
      background: rgba(20,10,6,0.5); border: 1px solid rgba(196,133,74,0.18);
      border-radius: 10px; padding: 16px 18px; margin-bottom: 20px;
      display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end;
    }
    .filter-bar .fg { display: flex; flex-direction: column; gap: 5px; min-width: 130px; flex: 1; }
    .filter-bar .fg label { font-size: 0.66rem; font-weight: 600; letter-spacing: 0.1em; text-transform: uppercase; color: #C4854A; }
    .filter-bar input[type="date"],
    .filter-bar select {
      background: rgba(30,14,8,0.75) !important; color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important; border-radius: 7px !important;
      padding: 8px 11px !important; font-family: 'Be Vietnam Pro', sans-serif !important;
      text-shadow: none !important; font-weight: 500 !important;
      -webkit-appearance: none; outline: none; width: 100%;
      transition: border-color 0.2s;
    }
    .filter-bar input:focus, .filter-bar select:focus { border-color: #C4854A !important; }
    .filter-bar input[type="date"]::-webkit-calendar-picker-indicator { filter: invert(0.7); }
    .filter-bar select option { background: #2C1810; }
    .filter-bar .filter-actions { display: flex; gap: 8px; align-items: flex-end; }
    .kb-btn-filter {
      background: linear-gradient(135deg, #C4854A, #a8612e);
      color: #2C1810; border: none; border-radius: 7px;
      padding: 9px 20px; font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 700; font-size: 0.82rem; cursor: pointer;
      text-shadow: none; transition: opacity 0.18s;
      white-space: nowrap;
    }
    .kb-btn-filter:hover { opacity: 0.87; }
    .kb-btn-reset {
      background: transparent; color: rgba(245,236,215,0.5);
      border: 1px solid rgba(245,236,215,0.18); border-radius: 7px;
      padding: 9px 14px; font-family: 'Be Vietnam Pro', sans-serif;
      font-size: 0.8rem; cursor: pointer; text-shadow: none;
      transition: color 0.18s, border-color 0.18s; white-space: nowrap;
    }
    .kb-btn-reset:hover { color: #F5ECD7; border-color: rgba(245,236,215,0.35); }
    .filter-active-tag { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; background: rgba(196,133,74,0.12); border: 1px solid rgba(196,133,74,0.28); border-radius: 20px; font-size: 0.7rem; color: #C4854A; font-weight: 600; }

    /* ── CHARTS ROW ── */
    .charts-row { display: grid; grid-template-columns: 3fr 2fr; gap: 18px; margin-bottom: 20px; }
    @media(max-width:900px) { .charts-row { grid-template-columns: 1fr; } }
    .chart-canvas-wrap { position: relative; width: 100%; }

    /* ── TABLE ── */
    .scroll-table {
      max-height: 320px; overflow-y: auto;
      border: 1px solid rgba(196,133,74,0.28);
      border-radius: 10px; overflow: hidden; overflow-y: auto; margin-bottom: 14px;
    }
    .scroll-table::-webkit-scrollbar { width: 4px; }
    .scroll-table::-webkit-scrollbar-thumb { background: #7E524E; border-radius: 10px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.8rem; background: rgba(18,8,4,0.88); }
    thead { position: sticky; top: 0; z-index: 5; }
    thead tr { background: rgba(10,4,2,0.95); }
    th {
      padding: 10px 13px; text-align: left;
      font-size: 0.65rem; font-weight: 600; letter-spacing: 0.11em;
      text-transform: uppercase; color: #C4854A;
      border-bottom: 2px solid rgba(196,133,74,0.35);
      border-right: 1px solid rgba(196,133,74,0.18);
      white-space: nowrap;
    }
    th:last-child { border-right: none; }
    td {
      padding: 9px 13px; color: #F5ECD7; vertical-align: middle;
      border-bottom: 1px solid rgba(196,133,74,0.12);
      border-right: 1px solid rgba(196,133,74,0.09);
    }
    td:last-child { border-right: none; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover td { background: rgba(196,133,74,0.07); }
    .empty-row td { text-align: center; color: rgba(245,236,215,0.35); padding: 28px; font-style: italic; }

    /* ── EXPORT ── */
    .kb-btn-export {
      background: rgba(196,133,74,0.15); color: #C4854A;
      border: 1px solid rgba(196,133,74,0.3); border-radius: 7px;
      padding: 8px 16px; font-family: 'Be Vietnam Pro', sans-serif;
      font-weight: 600; font-size: 0.8rem; cursor: pointer;
      text-shadow: none; transition: background 0.18s; white-space: nowrap;
    }
    .kb-btn-export:hover { background: rgba(196,133,74,0.28); }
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
    <span class="page-title-inject">Sales</span>
    <div class="hdr-user-info">
      Signed in as <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong>
      <span class="role-badge-hdr"><?php echo $_SESSION['role']; ?></span>
    </div>
  </header>

  <div class="app-body">
    <div class="app-body-navigation">
      <div class="nav-section-label">Navigation</div>
      <nav class="navigation">
        <a href="index.php"><i class="ph-browsers"></i><span>Inventory</span></a>
        <a href="orders.php"><i class="ph-check-square"></i><span>Customer Orders</span></a>
        <a href="sales.php" class="active"><i class="ph-file-text"></i><span>Sales</span></a>
        <div class="nav-divider"></div>
        <a href="kiosk.php" target="_blank" class="nav-kiosk"><i class="ph-storefront"></i><span>View Kiosk</span></a>
        <a href="logout.php"><i class="ph-sign-out"></i><span>Logout</span></a>
      </nav>
      <footer class="footer">
        <h1>Kapé Bella<small>&#169;</small></h1>
        <div>Web-Based Sales &amp;<br>Inventory System</div>
      </footer>
    </div>

    <div class="app-body-main-content">

      <!-- ── STAT CARDS ── -->
      <div class="stat-cards">
        <div class="stat-card">
          <div class="sc-label">Total Sales</div>
          <div class="sc-value">₱<?= number_format($totalSales, 2) ?></div>
          <div class="sc-sub"><?= $filterApplied ? htmlspecialchars($from).' → '.htmlspecialchars($to) : 'All time' ?></div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Units Sold</div>
          <div class="sc-value"><?= $totalQuantitySold ?></div>
          <div class="sc-sub">Paid orders only</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Best Seller</div>
          <div class="sc-value" style="font-size:1rem;line-height:1.2"><?= htmlspecialchars($bestSeller ?? '—') ?></div>
          <div class="sc-sub"><?= ($productCount[$bestSeller] ?? 0) ?> units sold</div>
        </div>
        <div class="stat-card">
          <div class="sc-label">Products</div>
          <div class="sc-value"><?= count($productSales) ?></div>
          <div class="sc-sub">Distinct products sold</div>
        </div>
      </div>

      <!-- ── FILTER BAR ── -->
      <form method="GET" action="sales.php" class="filter-bar">
        <div class="fg">
          <label>From Date</label>
          <input type="date" name="from" value="<?= htmlspecialchars($_GET['from'] ?? '') ?>">
        </div>
        <div class="fg">
          <label>To Date</label>
          <input type="date" name="to" value="<?= htmlspecialchars($_GET['to'] ?? '') ?>">
        </div>
        <div class="fg">
          <label>Chart Grouping</label>
          <select name="time_range">
            <option value="all"    <?= ($range==='all'     || $range==='') ? 'selected' : '' ?>>All Time (by Month)</option>
            <option value="weekly"    <?= $range==='weekly'    ? 'selected' : '' ?>>This Week (by Day)</option>
            <option value="monthly"   <?= $range==='monthly'   ? 'selected' : '' ?>>This Month (by Day)</option>
            <option value="quarterly" <?= $range==='quarterly' ? 'selected' : '' ?>>This Quarter (by Month)</option>
            <option value="yearly"    <?= $range==='yearly'    ? 'selected' : '' ?>>This Year (by Month)</option>
          </select>
        </div>
        <div class="filter-actions">
          <button type="submit" class="kb-btn-filter">Apply Filter</button>
          <a href="sales.php" class="kb-btn-reset">Reset</a>
        </div>
        <?php if ($filterApplied): ?>
        <div style="width:100%;display:flex;align-items:center;gap:8px;margin-top:2px">
          <span style="font-size:0.7rem;color:rgba(245,236,215,0.45)">Active filter:</span>
          <?php if (!empty($_GET['from']) || !empty($_GET['to'])): ?>
          <span class="filter-active-tag">📅 <?= htmlspecialchars($from) ?> → <?= htmlspecialchars($to) ?></span>
          <?php endif; ?>
          <?php if (!empty($_GET['time_range']) && $_GET['time_range'] !== 'all'): ?>
          <span class="filter-active-tag">📊 <?= ucfirst(htmlspecialchars($_GET['time_range'])) ?></span>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </form>

      <!-- ── CHARTS ── -->
      <div class="charts-row">
        <div class="kb-panel">
          <h2>Sales Over Time</h2>
          <div class="chart-canvas-wrap" style="height:260px">
            <canvas id="barChart"></canvas>
          </div>
        </div>
        <div class="kb-panel">
          <h2>Product Breakdown</h2>
          <div class="chart-canvas-wrap" style="height:260px">
            <canvas id="pieChart"></canvas>
          </div>
        </div>
      </div>

      <!-- ── SALES RECORDS TABLE ── -->
      <div class="kb-panel">
        <div class="panel-header">
          <h2>Sales Records</h2>
          <form method="POST" action="sales.php" style="margin:0">
            <input type="hidden" name="from" value="<?= htmlspecialchars($from) ?>">
            <input type="hidden" name="to"   value="<?= htmlspecialchars($to) ?>">
            <input type="hidden" name="range" value="<?= htmlspecialchars($range) ?>">
            <button type="submit" name="export_sales" class="kb-btn-export">↓ Export CSV</button>
          </form>
        </div>
        <div class="scroll-table">
          <table>
            <thead>
              <tr>
                <th>Customer</th><th>Product</th><th>Size</th>
                <th>Qty</th><th>Unit Price</th><th>Total</th>
                <th>Date</th><th>Payment</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($salesData)): ?>
                <?php foreach ($salesData as $sale): ?>
                <tr>
                  <td><?= htmlspecialchars($sale['customer_name']) ?></td>
                  <td><?= htmlspecialchars($sale['product_name']) ?></td>
                  <td><?= htmlspecialchars($sale['size']) ?></td>
                  <td><?= $sale['quantity'] ?></td>
                  <td>₱<?= number_format($sale['amount'] / max(1, $sale['quantity']), 2) ?></td>
                  <td><strong>₱<?= number_format($sale['total_amount'], 2) ?></strong></td>
                  <td><?= $sale['order_date'] ?></td>
                  <td><?= htmlspecialchars($sale['payment_method']) ?></td>
                </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr class="empty-row"><td colspan="8">No sales found for the selected range.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ── SALES SUMMARY ── -->
      <div class="kb-panel">
        <h2>Sales Summary (All Time)</h2>
        <div class="scroll-table">
          <table>
            <thead>
              <tr>
                <th>Product</th><th>Size</th><th>Total Qty Sold</th><th>Total Sales</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($summaryData as $row): ?>
              <tr>
                <td><?= htmlspecialchars($row['product_name']) ?></td>
                <td><?= htmlspecialchars($row['size']) ?></td>
                <td><?= $row['total_quantity'] ?></td>
                <td><strong>₱<?= number_format($row['total_sales'], 2) ?></strong></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div><!-- end main content -->
  </div><!-- end app-body -->
</div><!-- end app -->

<script src="https://unpkg.com/phosphor-icons"></script>
<script>
// ── CHART THEME ──
const CAR   = '#C4854A';
const CREAM = 'rgba(245,236,215,0.7)';
const CREAM_DIM = 'rgba(245,236,215,0.35)';
const GRID  = 'rgba(196,133,74,0.12)';
const PALETTE = [
  '#C4854A', '#a26769', '#d4a5a5',
  '#7dd8a0', '#7eb8d8', '#c8a86b',
  '#e4b87a', '#9b7ec8', '#7ec8b8'
];

Chart.defaults.font.family = "'Be Vietnam Pro', sans-serif";
Chart.defaults.color = CREAM_DIM;

// ── BAR CHART ──
const barLabels = <?= json_encode($barChartLabels) ?>;
const barData   = <?= json_encode($barChartData) ?>;

new Chart(document.getElementById('barChart'), {
  type: 'bar',
  data: {
    labels: barLabels,
    datasets: [{
      label: 'Total Sales (₱)',
      data: barData,
      backgroundColor: barData.map((_, i) => PALETTE[i % PALETTE.length] + 'CC'),
      borderColor:     barData.map((_, i) => PALETTE[i % PALETTE.length]),
      borderWidth: 1,
      borderRadius: 5,
      borderSkipped: false,
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: 'rgba(44,24,16,0.92)',
        titleColor: CAR,
        bodyColor: CREAM,
        borderColor: 'rgba(196,133,74,0.3)',
        borderWidth: 1,
        callbacks: {
          label: ctx => ' ₱' + ctx.parsed.y.toLocaleString('en-PH', {minimumFractionDigits:2})
        }
      }
    },
    scales: {
      x: {
        ticks: { color: CREAM_DIM, font: { size: 11 }, maxRotation: 45 },
        grid: { color: GRID },
        border: { color: 'rgba(196,133,74,0.2)' }
      },
      y: {
        beginAtZero: true,
        ticks: {
          color: CREAM_DIM, font: { size: 11 },
          callback: v => '₱' + v.toLocaleString()
        },
        grid: { color: GRID },
        border: { color: 'rgba(196,133,74,0.2)' }
      }
    }
  }
});

// ── DOUGHNUT CHART ──
const pieLabels = <?= json_encode($pieLabels) ?>;
const pieData   = <?= json_encode($pieData) ?>;

new Chart(document.getElementById('pieChart'), {
  type: 'doughnut',
  data: {
    labels: pieLabels,
    datasets: [{
      data: pieData,
      backgroundColor: PALETTE.map(c => c + 'CC'),
      borderColor:     PALETTE,
      borderWidth: 2,
      hoverOffset: 8
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '58%',
    plugins: {
      legend: {
        position: 'bottom',
        labels: {
          color: CREAM_DIM,
          font: { size: 11 },
          padding: 14,
          usePointStyle: true,
          pointStyleWidth: 10
        }
      },
      tooltip: {
        backgroundColor: 'rgba(44,24,16,0.92)',
        titleColor: CAR,
        bodyColor: CREAM,
        borderColor: 'rgba(196,133,74,0.3)',
        borderWidth: 1,
        callbacks: {
          label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + ' units'
        }
      }
    }
  }
});
</script>
<script src="js/idle.js"></script>
</body>
</html>
