<?php
session_start();

if (!isset($_SESSION['loggedin'])) {
    header('Location: loginpage.php');
    exit;
}

if (!in_array($_SESSION['role'], ['owner', 'staff'])) {
    header('Location: errors/access_denied2.php'); 
    exit;
}

include 'db.php';

if (isset($_POST['remove_order'])) {
    include 'db.php'; // make sure db connection is present

    $delete_order_id = $_POST['delete_order_id'];

    // ✅ Change table name to match your actual orders table
    $delete_query = "DELETE FROM orders WHERE id = ?";
    $stmt = mysqli_prepare($conn, $delete_query);

    if (!$stmt) {
        die("Prepare failed: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmt, "i", $delete_order_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    // Redirect to prevent resubmission
    header("Location: orders.php");
    exit();
}

// Add order
if (isset($_POST['add_order'])) {
  $order_date = $_POST['order_date'];
  $customer_name = $_POST['customer_name'];
  $product_names = $_POST['product_name'];
  $sizes = $_POST['size'];
  $quantities = $_POST['quantity'];

  // Auto-generate order number ONCE
  $dateCode = date('Ymd');
  $randomNum = str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
  $order_no = "ORD_" . $dateCode . "_" . $randomNum;

  $grand_total = 0;
  $product_summary = [];
  $size_summary = [];
  $quantity_summary = [];

  // Step 1: Insert empty order first (with 0 total)
  $insertOrder = $conn->prepare("INSERT INTO orders (order_no, order_date, customer_name, total_amount) VALUES (?, ?, ?, 0)");
  $insertOrder->bind_param("sss", $order_no, $order_date, $customer_name);
  $insertOrder->execute();
  $insertOrder->close();

  for ($i = 0; $i < count($product_names); $i++) {
    $product_name = trim($product_names[$i]);
    $size = trim($sizes[$i]);
    $quantity = (int) $quantities[$i];

    // Skip empty entries
    if (empty($product_name) || empty($size) || $quantity <= 0) continue;

    // 1. Check stock
    $check = $conn->prepare("SELECT quantity FROM inventory WHERE product_name = ? AND size = ?");
    $check->bind_param("ss", $product_name, $size);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows === 0) {
      echo "<script>alert('Product and size not found: $product_name ($size)'); window.location.href='orders.php';</script>";
      exit;
    }

    $row = $result->fetch_assoc();
    $stock = (int) $row['quantity'];
    if ($quantity > $stock) {
      echo "<script>alert('Not enough stock for $product_name ($size). Available: $stock'); window.location.href='orders.php';</script>";
      exit;
    }
    $check->close();

    // 2. Get unit price
    $stmt = $conn->prepare("SELECT unit_price FROM prices WHERE product_name = ? AND size = ?");
    $stmt->bind_param("ss", $product_name, $size);
    $stmt->execute();
    $result = $stmt->get_result();
    $unit_price = ($row = $result->fetch_assoc()) ? $row['unit_price'] : 0;
    $stmt->close();

    $amount = $unit_price * $quantity;
    $grand_total += $amount;

    // 3. Save to order_items
    $insertItem = $conn->prepare("INSERT INTO order_items (order_no, product_name, size, quantity, amount) VALUES (?, ?, ?, ?, ?)");
    $insertItem->bind_param("sssii", $order_no, $product_name, $size, $quantity, $amount);
    $insertItem->execute();
    $insertItem->close();

// Define a function to try fulfilling the order
function tryFulfillingOrder($conn, $product_name, $size, &$remaining_quantity) {
    // Get the inventory for the requested product and size, ordered by date_received (FIFO)
    $inventory_check = $conn->prepare("SELECT id, quantity, date_received FROM inventory WHERE product_name = ? AND size = ? AND quantity > 0 ORDER BY date_received ASC");
    $inventory_check->bind_param("ss", $product_name, $size);
    $inventory_check->execute();
    $inventory_result = $inventory_check->get_result();

    // Loop through the inventory and try to fulfill the order
    while ($inventory_row = $inventory_result->fetch_assoc()) {
        if ($remaining_quantity > 0) {
            $batch_id = $inventory_row['id'];
            $available_stock = $inventory_row['quantity'];

            // If the available stock in the batch is enough to fulfill the order
            if ($remaining_quantity <= $available_stock) {
                $update_batch = $conn->prepare("UPDATE inventory SET quantity = quantity - ? WHERE id = ?");
                $update_batch->bind_param("ii", $remaining_quantity, $batch_id);
                $update_batch->execute();
                $remaining_quantity = 0;
                $update_batch->close();
            } else {
                // If the available stock in this batch is not enough, deduct all stock
                $update_batch = $conn->prepare("UPDATE inventory SET quantity = 0 WHERE id = ?");
                $update_batch->bind_param("i", $batch_id);
                $update_batch->execute();
                $remaining_quantity -= $available_stock;
                $update_batch->close();
            }
        }
    }
    $inventory_check->close();
}

// Start by attempting to fulfill the order for the requested product and size
$remaining_quantity = $quantity; // The total quantity needed to deduct

// Try fulfilling the order with the requested product and size
tryFulfillingOrder($conn, $product_name, $size, $remaining_quantity);

// If there's still remaining quantity, try with alternative sizes or products
if ($remaining_quantity > 0) {
    // Check if we should try a different size of the same product
    if ($size != '375 ml') { // Example: Try a different size, like '375 ml' to '188 ml'
        tryFulfillingOrder($conn, $product_name, '375 ml', $remaining_quantity);
    } elseif ($size != '188 ml') { // Or another size (just an example)
        tryFulfillingOrder($conn, $product_name, '188 ml', $remaining_quantity);
    }

    // If there's still remaining quantity, try a different product (fallback)
    if ($remaining_quantity > 0) {
        if ($product_name != 'Spanish Latte') {
            tryFulfillingOrder($conn, 'Spanish Latte', $size, $remaining_quantity);
        } elseif ($product_name != 'Mocha') {
            tryFulfillingOrder($conn, 'Mocha', $size, $remaining_quantity);
        }
        // You can add more product fallbacks here as needed (Choco Hazelnut, etc.)
    }
}

// After trying alternative products or sizes, check if stock was updated or if we still have unfulfilled quantity
if ($remaining_quantity > 0) {
    echo "<script>alert('Not enough stock to fulfill the order for $product_name ($size).'); window.location.href='orders.php';</script>";
    exit;
}

// Check if stock was updated after order
$inventory_check = $conn->prepare("SELECT id, quantity FROM inventory WHERE product_name = ? AND size = ?");
$inventory_check->bind_param("ss", $product_name, $size);
$inventory_check->execute();
$inventory_result = $inventory_check->get_result();
// Debug output removed for security
$inventory_result->free_result();




    // 5. Summarize
    $product_summary[] = $product_name;
    $size_summary[] = $size;
    $quantity_summary[] = $quantity;
  }

  // Final order summary
  $products_text = implode(", ", $product_summary);
  $sizes_text = implode(", ", $size_summary);
  $quantities_text = implode(", ", $quantity_summary);

  // 6. Update the final order total
  $updateOrder = $conn->prepare("UPDATE orders SET total_amount = ? WHERE order_no = ?");
  $updateOrder->bind_param("ds", $grand_total, $order_no);
  $updateOrder->execute();
  $updateOrder->close();

  header("Location: orders.php?success=1");
  exit;
}

// Update a single order inline
if (isset($_POST['update_single_order'])) {
    $order_id = $_POST['order_id'] ?? null; 
    $delivery_status = $_POST['delivery_status'] ?? '';
    $payment_status = $_POST['payment_status'] ?? '';
    $payment_date = $_POST['payment_date'] ?? '';
    $payment_method = $_POST['payment_method'] ?? '';

    if ($order_id) {
        // Fetch current payment status and order details
        // Use prepared statement — $order_id must be integer
        $order_id = (int) $order_id;
        $stmt_ord = $conn->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt_ord->bind_param("i", $order_id);
        $stmt_ord->execute();
        $currentOrder = $stmt_ord->get_result()->fetch_assoc();
        $stmt_ord->close();
        $previous_status = $currentOrder['payment_status'];
        $product = $currentOrder['product_name'];
        $size = $currentOrder['size'];
        $qty = $currentOrder['quantity'];

        // Adjust inventory if status changes
        if ($previous_status !== 'Canceled' && $payment_status === 'Canceled') {
            // RETURN stock to inventory
            $returnStock = $conn->prepare("UPDATE inventory SET quantity = quantity + ? WHERE product_name = ? AND size = ?");
            $returnStock->bind_param("iss", $qty, $product, $size);
            $returnStock->execute();
            $returnStock->close();

            // Clear payment fields for canceled orders
            $payment_method = null;
            $payment_date = null;
        }

        if ($previous_status !== 'Paid' && $payment_status === 'Paid') {
            // DEDUCT stock from inventory
            $deductStock = $conn->prepare("UPDATE inventory SET quantity = quantity - ? WHERE product_name = ? AND size = ?");
            $deductStock->bind_param("iss", $qty, $product, $size);
            $deductStock->execute();
            $deductStock->close();
        }

        // Update order details
        $updateStmt = $conn->prepare("UPDATE orders SET 
            delivery_status = ?, 
            payment_status = ?, 
            payment_method = ?, 
            payment_date = ? 
            WHERE id = ?");
        $updateStmt->bind_param("ssssi", $delivery_status, $payment_status, $payment_method, $payment_date, $order_id);
        $updateStmt->execute();
        $updateStmt->close();

        header("Location: orders.php");
        exit;
    } else {
        echo "<script>console.error('Order ID missing');</script>";
    }
}




// Export to CSV
if (isset($_POST['export_orders'])) {
    // Set CSV headers
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=orders_report.csv');

    $output = fopen('php://output', 'w');

    // Column headings
    fputcsv($output, ['Order No', 'Order Date', 'Product', 'Size', 'Quantity', 'Amount', 'Total Amount', 'Payment Method', 'Payment Date']);

    // Fetch all orders
    $orders_sql = "SELECT * FROM orders";
    $orders_result = $conn->query($orders_sql);

    while ($order = $orders_result->fetch_assoc()) {
        $order_no = $order['order_no'];

        // Fetch items for this order
        $items_stmt = $conn->prepare("SELECT * FROM order_items WHERE order_no = ?");
        $items_stmt->bind_param("s", $order_no);
        $items_stmt->execute();
        $items_result = $items_stmt->get_result();

        while ($item = $items_result->fetch_assoc()) {
            // Output each item row as part of the order
            fputcsv($output, [
                $order['order_no'],
                $order['order_date'],
                $item['product_name'],
                $item['size'],
                $item['quantity'],
                $item['amount'],
                $order['total_amount'],
                $order['payment_method'],
                $order['payment_date']
            ]);
        }
    }

    fclose($output);
    exit;
}

// Add or update price
if (isset($_POST['add_price'])) {
  $prod  = htmlspecialchars(trim($_POST['price_product']));
  $sz    = htmlspecialchars(trim($_POST['price_size']));
  $price = (float) $_POST['unit_price'];

  if (!empty($prod) && !empty($sz) && $price >= 0) {
    $stmt_cp = $conn->prepare("SELECT id FROM prices WHERE product_name = ? AND size = ?");
    $stmt_cp->bind_param("ss", $prod, $sz);
    $stmt_cp->execute();
    if ($stmt_cp->get_result()->num_rows > 0) {
      $stmt_up = $conn->prepare("UPDATE prices SET unit_price = ? WHERE product_name = ? AND size = ?");
      $stmt_up->bind_param("dss", $price, $prod, $sz);
      $stmt_up->execute();
      $stmt_up->close();
    } else {
      $stmt_ip = $conn->prepare("INSERT INTO prices (product_name, size, unit_price) VALUES (?, ?, ?)");
      $stmt_ip->bind_param("ssd", $prod, $sz, $price);
      $stmt_ip->execute();
      $stmt_ip->close();
    }
    $stmt_cp->close();
  }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer Orders — Kapé Bella</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="./style.css">
  <style>
    /* ── GLOBAL ── */
    * { box-sizing: border-box; }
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
    .logo-icon img {
      height: 54px; width: 80px; object-fit: cover; object-position: center;
      border-radius: 8px; border: 2px solid #C4854A; display: block;
    }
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
    .navigation a::after {
      content: ''; position: absolute; inset: 0;
      background: linear-gradient(90deg, transparent, rgba(196,133,74,0.07), transparent);
      opacity: 0; transition: opacity 0.3s ease; border-radius: 10px;
    }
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
    .service-section, .transfer-section, .add-product-section {
      background: linear-gradient(145deg, rgba(126,82,78,0.22), rgba(20,10,6,0.65));
      border: 1px solid rgba(196,133,74,0.2);
      border-radius: 12px; padding: 20px 22px; margin-bottom: 20px;
    }
    .service-section h2, .transfer-section h2, .transfer-section-header-order h2,
    .add-product-section h3 {
      font-family: 'Playfair Display', serif; font-size: 1.05rem; font-weight: 700;
      color: #F5ECD7; margin-bottom: 14px; padding-bottom: 10px;
      border-bottom: 1px solid rgba(196,133,74,0.2);
      text-shadow: 0 1px 4px rgba(0,0,0,0.5);
    }

    /* ── MANAGE FORM LAYOUT (shared w/ inventory style) ── */
    .manage-forms-row { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; }
    .manage-form { display: flex; gap: 10px; align-items: flex-end; }
    .manage-input-wrap { display: flex; flex-direction: column; gap: 5px; min-width: 160px; max-width: 260px; }
    .manage-input-wrap label { font-size: 0.67rem; font-weight: 600; letter-spacing: 0.1em; text-transform: uppercase; color: #C4854A; }
    .manage-input-wrap select,
    .manage-input-wrap input {
      background: rgba(30,14,8,0.75) !important; color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important; border-radius: 7px !important;
      padding: 9px 12px !important; font-family: 'Be Vietnam Pro', sans-serif !important;
      font-size: 0.84rem !important; text-shadow: none !important;
      -webkit-appearance: none; outline: none; width: 100%;
      transition: border-color 0.2s;
    }
    .manage-input-wrap select:focus, .manage-input-wrap input:focus { border-color: #C4854A !important; }
    .manage-input-wrap select option { background: #2C1810; }

    /* ── FORM INPUTS ── */
    .service-section select,
    .service-section input[type="text"],
    .service-section input[type="number"],
    .service-section input[type="date"] {
      background: rgba(30,14,8,0.75) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important;
      border-radius: 7px !important;
      padding: 9px 12px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      text-shadow: none !important; font-weight: 500 !important;
      -webkit-appearance: none;
    }
    .service-section select option { background: #2C1810; }
    .service-section label {
      display: block; font-size: 0.67rem; font-weight: 600;
      letter-spacing: 0.1em; text-transform: uppercase;
      color: #C4854A; margin-bottom: 5px; text-shadow: none;
    }

    /* ── BUTTONS ── */
    button[name="add_order"],
    .service-section button[type="button"],
    .service-section button[type="submit"] {
      background: linear-gradient(135deg, #C4854A, #a8612e) !important;
      color: #2C1810 !important; border: none !important;
      border-radius: 7px !important; padding: 9px 18px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 700 !important; font-size: 0.81rem !important;
      cursor: pointer !important; text-shadow: none !important;
      transition: opacity 0.18s !important;
    }
    button[name="add_order"]:hover { opacity: 0.87 !important; }

    .refresh-btn {
      background: transparent !important; color: rgba(245,236,215,0.55) !important;
      border: 1px solid rgba(245,236,215,0.18) !important; border-radius: 7px !important;
      padding: 5px 13px !important; font-size: 0.76rem !important; cursor: pointer !important;
      transition: color 0.18s, border-color 0.18s !important;
      position: static !important; margin: 0 !important; text-shadow: none !important;
    }
    .refresh-btn:hover { color: #F5ECD7 !important; border-color: rgba(245,236,215,0.35) !important; }

    /* Save / update buttons inside table */
    button[name="update_single_order"] {
      background: rgba(196,133,74,0.15) !important; color: #C4854A !important;
      border: 1px solid rgba(196,133,74,0.3) !important; border-radius: 6px !important;
      padding: 5px 11px !important; font-size: 0.75rem !important;
      font-weight: 600 !important; cursor: pointer !important;
      transition: background 0.18s !important; text-shadow: none !important;
    }
    button[name="update_single_order"]:hover { background: rgba(196,133,74,0.28) !important; }

    button[name="remove_order"] {
      background: rgba(200,80,80,0.15) !important; color: #f08080 !important;
      border: 1px solid rgba(200,80,80,0.3) !important; border-radius: 6px !important;
      padding: 5px 11px !important; font-size: 0.75rem !important;
      font-weight: 600 !important; cursor: pointer !important;
      transition: background 0.18s !important; text-shadow: none !important;
    }
    button[name="remove_order"]:hover { background: rgba(200,80,80,0.28) !important; }

    /* Receipt button */
    .receipt-btn, a[href*="generate_invoice"] button {
      background: rgba(196,133,74,0.12) !important; color: #C4854A !important;
      border: 1px solid rgba(196,133,74,0.28) !important; border-radius: 6px !important;
      padding: 5px 11px !important; font-size: 0.75rem !important;
      font-weight: 600 !important; cursor: pointer !important;
      text-shadow: none !important;
    }

    /* Add Row button */
    button[onclick="addRow()"] {
      background: transparent !important; color: rgba(245,236,215,0.55) !important;
      border: 1px dashed rgba(196,133,74,0.35) !important; border-radius: 7px !important;
      padding: 8px 16px !important; font-size: 0.8rem !important;
      cursor: pointer !important; transition: border-color 0.18s, color 0.18s !important;
    }
    button[onclick="addRow()"]:hover { border-color: #C4854A !important; color: #C4854A !important; }

    /* Remove row button */
    button.remove-row {
      background: rgba(200,80,80,0.12) !important; color: #f08080 !important;
      border: 1px solid rgba(200,80,80,0.25) !important; border-radius: 6px !important;
      padding: 6px 11px !important; font-size: 0.75rem !important; cursor: pointer !important;
    }

    /* ── TABLE ── */
    .scroll-table {
      max-height: 340px; overflow-y: auto;
      border: 1px solid rgba(196,133,74,0.28);
      border-radius: 10px; overflow: hidden; overflow-y: auto; margin-bottom: 14px;
    }
    .scroll-table::-webkit-scrollbar { width: 4px; }
    .scroll-table::-webkit-scrollbar-thumb { background: #7E524E; border-radius: 10px; }
    .transfer-section table {
      background: rgba(18,8,4,0.88) !important;
      font-size: 0.8rem !important; color: #F5ECD7 !important;
      border-collapse: collapse !important; width: 100% !important;
    }
    .transfer-section table th {
      background: rgba(10,4,2,0.95) !important; color: #C4854A !important;
      font-size: 0.65rem !important; letter-spacing: 0.11em !important;
      text-transform: uppercase !important; padding: 11px 12px !important;
      border-bottom: 2px solid rgba(196,133,74,0.35) !important;
      border-right: 1px solid rgba(196,133,74,0.18) !important; font-weight: 600 !important;
      white-space: nowrap !important;
    }
    .transfer-section table th:last-child { border-right: none !important; }
    .transfer-section table td {
      padding: 9px 12px !important;
      border-bottom: 1px solid rgba(196,133,74,0.12) !important;
      border-right: 1px solid rgba(196,133,74,0.09) !important;
      color: #F5ECD7 !important; vertical-align: middle !important;
    }
    .transfer-section table td:last-child { border-right: none !important; }
    .transfer-section table tr:last-child td { border-bottom: none !important; }
    .transfer-section table tr:hover td { background: rgba(196,133,74,0.07) !important; }

    /* inline selects/inputs inside table cells */
    .transfer-section table td select,
    .transfer-section table td input[type="date"] {
      background: rgba(30,14,8,0.8) !important; color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.3) !important; border-radius: 5px !important;
      padding: 4px 8px !important; font-size: 0.77rem !important;
      text-shadow: none !important; -webkit-appearance: none;
    }

    /* ── SECTION HEADER ROW ── */
    .transfer-section-header-order {
      display: flex; align-items: center; justify-content: space-between;
      margin-bottom: 12px; width: 100%;
    }
    .container { position: static; }

    /* ── FORM INPUT UTILITY CLASS (replaces all old inline styles) ── */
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

    /* ── ADD ORDER FORM LAYOUT ── */
    /* ── ADD ORDER FORM — unified grid so all rows align ── */
    .add-order-grid {
      display: grid;
      /* Col 1: Customer Name (same width as Product)
         Col 2: Order Date (same width as Size)
         Col 3: Qty placeholder
         Col 4: btn placeholder */
      grid-template-columns: 2fr 1.5fr 120px 42px;
      gap: 12px;
      margin-bottom: 0;
    }
    /* Customer name spans col 1, date spans col 2, cols 3+4 are empty spacers */
    .add-order-grid .aog-field:nth-child(1) { grid-column: 1; }
    .add-order-grid .aog-field:nth-child(2) { grid-column: 2; }

    .aog-field { display: flex; flex-direction: column; gap: 5px; }
    .aog-label {
      font-size: 0.67rem; font-weight: 600; letter-spacing: 0.1em;
      text-transform: uppercase; color: #C4854A; text-shadow: none;
    }
    .aog-label-sm {
      font-size: 0.65rem; font-weight: 600; letter-spacing: 0.08em;
      text-transform: uppercase; color: rgba(196,133,74,0.8); text-shadow: none;
    }

    /* Section divider label */
    .order-items-label {
      font-size: 0.67rem; font-weight: 600; letter-spacing: 0.1em;
      text-transform: uppercase; color: #C4854A;
      margin: 14px 0 8px;
    }

    /* Product rows — same 4-column grid as top row */
    #product-rows { display: flex; flex-direction: column; gap: 8px; margin-bottom: 0; }
    .product-row {
      display: grid;
      grid-template-columns: 2fr 1.5fr 120px 42px;
      gap: 12px;
      align-items: flex-end;
    }

    /* Buttons row — left-aligned below product rows */
    .order-btn-row {
      display: flex;
      gap: 10px;
      margin-top: 12px;
      justify-content: flex-start;
    }
    .kb-btn-add-row {
      background: transparent !important; color: rgba(196,133,74,0.8) !important;
      border: 1px dashed rgba(196,133,74,0.45) !important; border-radius: 7px !important;
      padding: 9px 18px !important; font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 600 !important; font-size: 0.82rem !important; cursor: pointer !important;
      transition: border-color 0.2s, color 0.2s !important; white-space: nowrap !important;
    }
    .kb-btn-add-row:hover { border-color: #C4854A !important; color: #C4854A !important; }
    .kb-btn-place-order {
      background: linear-gradient(135deg, #C4854A, #a8612e) !important;
      color: #2C1810 !important; border: none !important; border-radius: 7px !important;
      padding: 9px 22px !important; font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 700 !important; font-size: 0.82rem !important; cursor: pointer !important;
      box-shadow: 0 3px 9px rgba(196,133,74,0.22) !important;
      transition: opacity 0.18s !important; white-space: nowrap !important;
    }
    .kb-btn-place-order:hover { opacity: 0.88 !important; }

    .kb-btn-remove-row {
      width: 42px; height: 42px; flex-shrink: 0;
      background: rgba(200,80,80,0.15) !important; color: #f08080 !important;
      border: 1px solid rgba(200,80,80,0.35) !important; border-radius: 7px !important;
      font-size: 1rem !important; cursor: pointer !important;
      display: flex; align-items: center; justify-content: center;
      transition: background 0.18s, border-color 0.18s !important;
      line-height: 1; padding: 0 !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 400 !important;
    }
    .kb-btn-remove-row:hover { background: rgba(200,80,80,0.3) !important; border-color: rgba(200,80,80,0.55) !important; }

    /* Save Price button — matches Add Product/Add Size style exactly */
    .kb-btn-save-price {
      background: rgba(196,133,74,0.15) !important;
      color: #C4854A !important;
      border: 1px solid rgba(196,133,74,0.3) !important;
      border-radius: 7px !important;
      padding: 9px 16px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-weight: 600 !important;
      font-size: 0.81rem !important;
      cursor: pointer !important;
      text-shadow: none !important;
      letter-spacing: 0 !important;
      white-space: nowrap !important;
      align-self: flex-end !important;
      transition: background 0.18s !important;
      flex-shrink: 0 !important;
    }
    .kb-btn-save-price:hover { background: rgba(196,133,74,0.28) !important; }

    /* ── INLINE TABLE SELECTS / INPUTS ── */
    .kb-td-select {
      background: rgba(30,14,8,0.8) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.3) !important;
      border-radius: 5px !important;
      padding: 5px 8px !important;
      font-size: 0.77rem !important;
      text-shadow: none !important;
      -webkit-appearance: none;
      cursor: pointer;
    }
    .kb-td-input {
      background: rgba(30,14,8,0.8) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.28) !important;
      border-radius: 5px !important;
      padding: 5px 8px !important;
      font-size: 0.77rem !important;
      text-shadow: none !important;
    }
    input[type="date"].kb-td-input::-webkit-calendar-picker-indicator { filter: invert(0.7); }

    /* ── TABLE ACTION BUTTONS ── */
    .kb-btn-save {
      background: rgba(196,133,74,0.15) !important;
      color: #C4854A !important;
      border: 1px solid rgba(196,133,74,0.3) !important;
      border-radius: 6px !important;
      padding: 5px 11px !important;
      font-size: 0.75rem !important; font-weight: 600 !important;
      cursor: pointer !important; transition: background 0.18s !important;
      text-shadow: none !important;
    }
    .kb-btn-save:hover { background: rgba(196,133,74,0.28) !important; }

    .kb-btn-receipt {
      background: rgba(196,133,74,0.12) !important;
      color: #C4854A !important;
      border: 1px solid rgba(196,133,74,0.28) !important;
      border-radius: 6px !important;
      padding: 5px 11px !important;
      font-size: 0.75rem !important; font-weight: 600 !important;
      cursor: pointer !important; text-shadow: none !important;
      text-decoration: none; display: inline-block;
    }
    .kb-btn-receipt-disabled {
      background: rgba(100,100,100,0.1) !important;
      color: rgba(245,236,215,0.25) !important;
      border: 1px solid rgba(245,236,215,0.1) !important;
      border-radius: 6px !important;
      padding: 5px 11px !important;
      font-size: 0.75rem !important;
      cursor: not-allowed !important; text-shadow: none !important;
    }
    .kb-btn-remove {
      background: rgba(200,80,80,0.12) !important;
      color: #f08080 !important;
      border: 1px solid rgba(200,80,80,0.28) !important;
      border-radius: 6px !important;
      padding: 5px 11px !important;
      font-size: 0.75rem !important; font-weight: 600 !important;
      cursor: pointer !important; transition: background 0.18s !important;
      text-shadow: none !important;
    }
    .kb-btn-remove:hover { background: rgba(200,80,80,0.25) !important; }

    /* ── SET PRICES SECTION ── */
    .price-form-row {
      display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end;
    }
    .price-form-row .pf-group {
      display: flex; flex-direction: column; gap: 5px; min-width: 140px; flex: 1;
    }
    .price-form-row .pf-group label {
      font-size: 0.67rem; font-weight: 600; letter-spacing: 0.1em;
      text-transform: uppercase; color: #C4854A; text-shadow: none;
    }
    .price-form-row .pf-group input,
    .price-form-row .pf-group select {
      background: rgba(30,14,8,0.75) !important;
      color: #F5ECD7 !important;
      border: 1px solid rgba(196,133,74,0.35) !important;
      border-radius: 7px !important; padding: 9px 12px !important;
      font-family: 'Be Vietnam Pro', sans-serif !important;
      font-size: 0.84rem !important; text-shadow: none !important;
      -webkit-appearance: none; outline: none; width: 100%;
      transition: border-color 0.2s;
    }
    .price-form-row .pf-group input:focus,
    .price-form-row .pf-group select:focus { border-color: #C4854A !important; }
    .price-form-row .pf-group select option { background: #2C1810; }

    /* product-row defined above in add order form section */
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
    <span class="page-title-inject">Customer Orders</span>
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
        <a href="orders.php" class="active"><i class="ph-check-square"></i><span>Customer Orders</span></a>
        <a href="sales.php"><i class="ph-file-text"></i><span>Sales</span></a>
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
      <!-- Add Order Form -->
      <section class="service-section">
        <h2>Add Customer Order</h2>
<form method="POST" action="orders.php" id="addOrderForm">

  <!-- Row 1: Customer Name + Order Date — same grid as product rows -->
  <div class="add-order-grid">
    <div class="aog-field">
      <label class="aog-label">Customer Name</label>
      <input type="text" name="customer_name" autocomplete="off" required class="kb-input" placeholder="e.g. Maria Santos">
    </div>
    <div class="aog-field">
      <label class="aog-label">Order Date</label>
      <input type="date" name="order_date" required value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" class="kb-input">
    </div>
  </div>

  <!-- Product Rows — same 4-column grid -->
  <div class="order-items-label">Order Items</div>
  <div id="product-rows">
    <div class="product-row">
      <div class="aog-field">
        <label class="aog-label-sm">Product</label>
        <select name="product_name[]" required class="kb-input">
          <option value="">Select Product</option>
          <?php
          $products = mysqli_query($conn, "SELECT * FROM products ORDER BY product_name ASC");
          while ($prod = mysqli_fetch_assoc($products)) {
            echo "<option value='{$prod['product_name']}'>{$prod['product_name']}</option>";
          }
          ?>
        </select>
      </div>
      <div class="aog-field">
        <label class="aog-label-sm">Size</label>
        <select name="size[]" required class="kb-input">
          <option value="">Select Size</option>
          <?php
          $sizes = mysqli_query($conn, "SELECT * FROM sizes ORDER BY size_label ASC");
          while ($s = mysqli_fetch_assoc($sizes)) {
            echo "<option value='{$s['size_label']}'>{$s['size_label']}</option>";
          }
          ?>
        </select>
      </div>
      <div class="aog-field">
        <label class="aog-label-sm">Quantity</label>
        <input type="number" name="quantity[]" required class="kb-input" min="1" placeholder="0">
      </div>
      <div class="aog-field" style="align-self:flex-end">
        <!-- spacer — first row has no remove button -->
      </div>
    </div>
  </div>

  <!-- Buttons — aligned under Qty + remove col -->
  <div class="order-btn-row">
    <button type="button" onclick="addRow()" class="kb-btn-add-row">+ Add Row</button>
    <button type="submit" name="add_order" class="kb-btn-place-order">Place Order</button>
  </div>

</form>
      </section>

      <!-- Orders Table -->
<section class="transfer-section">
  <div class="transfer-section-header-order">
    <h2>Order Records</h2>
    <div class="container">
      <form method="GET" action="orders.php">
        <button type="submit" class="refresh-btn">↻ Refresh</button>
      </form>
    </div>
  </div>

        <form method="POST" action="orders.php">
  <div class="scroll-table" style="max-height:340px;overflow-y:auto;margin-bottom:14px;overflow-x:auto;">
    <table>
      <thead>
        <tr>
          <th>Order No</th>
          <th>Order Date</th>
          <th>Customer</th>
          <th>Product</th>
          <th>Size</th>
          <th>Qty</th>
          <th>Amount</th>
          <th>Total</th>
          <th>Delivery Status</th>
          <th>Payment Status</th>
          <th>Payment Date</th>
          <th>Payment Method</th>
          <th>Actions</th>
          <th>Receipt</th>
          <th>Remove</th>
        </tr>
      </thead>
      <tbody>
<?php
$orderQuery = mysqli_query($conn, "SELECT * FROM orders ORDER BY order_date DESC");

while ($order = mysqli_fetch_assoc($orderQuery)) {
  $order_no = $order['order_no'];
  $stmt_items = $conn->prepare("SELECT * FROM order_items WHERE order_no = ?");
  $stmt_items->bind_param("s", $order_no);
  $stmt_items->execute();
  $itemsResult = $stmt_items->get_result();
  $items = [];

  while ($item = $itemsResult->fetch_assoc()) {
    $items[] = $item;
  }
  $stmt_items->close();

  $rowspan = count($items);

  foreach ($items as $index => $item) {
    echo "<tr>";
    echo "<form method='POST' action='orders.php'>";

    // Only show order-level info on the first item row
	if ($index === 0) {
        echo "<td rowspan='{$rowspan}'>" . htmlspecialchars($order['order_no']) . "</td>";
        echo "<td rowspan='{$rowspan}'>" . htmlspecialchars($order['order_date']) . "</td>";
        echo "<td rowspan='{$rowspan}'>" . htmlspecialchars($order['customer_name']) . "</td>";
    }

    echo "<td>" . htmlspecialchars($item['product_name']) . "</td>";
    echo "<td>" . htmlspecialchars($item['size']) . "</td>";
    echo "<td>" . (int)$item['quantity'] . "</td>";
    
	$product_name = $item['product_name'];
    $size = $item['size'];
    $stmt_up2 = $conn->prepare("SELECT unit_price FROM prices WHERE product_name = ? AND size = ? LIMIT 1");
    $stmt_up2->bind_param("ss", $product_name, $size);
    $stmt_up2->execute();
    $res_up2 = $stmt_up2->get_result();
    $unit_price = 0;
    if ($row_up2 = $res_up2->fetch_assoc()) {
        $unit_price = $row_up2['unit_price'];
    }
    $stmt_up2->close();

    echo "<td>₱" . number_format($unit_price, 2) . "</td>"; // Unit price per item

    // Show total only on first row
    if ($index === 0) {
      echo "<td rowspan='{$rowspan}'>₱" . number_format((float)$order['total_amount'], 2) . "</td>";

      // Delivery Status
      echo "<td rowspan='{$rowspan}'>
<select name='delivery_status' class='kb-td-select'>
  <option value='Pending' ".($order['delivery_status'] == 'Pending' ? 'selected' : '').">Pending</option>
  <option value='Delivered' ".($order['delivery_status'] == 'Delivered' ? 'selected' : '').">Delivered</option>
</select>
      </td>";

      // Payment Status
      if (in_array($order['payment_status'], ['Paid', 'Canceled'])) {
        echo "<td rowspan='{$rowspan}'>{$order['payment_status']}<input type='hidden' name='payment_status' value='{$order['payment_status']}'></td>";
      } else {
        echo "<td rowspan='{$rowspan}'>
          <select name='payment_status' class='kb-td-select'>
            <option value='Unpaid' ".($order['payment_status'] == 'Unpaid' ? 'selected' : '').">Unpaid</option>
            <option value='Paid' ".($order['payment_status'] == 'Paid' ? 'selected' : '').">Paid</option>
            <option value='Canceled' ".($order['payment_status'] == 'Canceled' ? 'selected' : '').">Canceled</option>
          </select>
        </td>";
      }

      // Payment Date
if (in_array($order['payment_status'], ['Paid', 'Canceled'])) {
    echo "<td rowspan='{$rowspan}'>{$order['payment_date']}<input type='hidden' name='payment_date' value='{$order['payment_date']}'></td>";
} else {
    echo "<td rowspan='{$rowspan}'><input type='date' name='payment_date' value='{$order['payment_date']}' class='kb-td-input'></td>";
}

      // Payment Method
      if (in_array($order['payment_status'], ['Paid', 'Canceled'])) {
        echo "<td rowspan='{$rowspan}'>{$order['payment_method']}<input type='hidden' name='payment_method' value='{$order['payment_method']}'></td>";
      } else {
        echo "<td rowspan='{$rowspan}'>
          <select name='payment_method' class='kb-td-select'>
            <option value='Cash' ".($order['payment_method'] == 'Cash' ? 'selected' : '').">Cash</option>
            <option value='Gcash' ".($order['payment_method'] == 'Gcash' ? 'selected' : '').">Gcash</option>
            <option value='Maya' ".($order['payment_method'] == 'Maya' ? 'selected' : '').">Maya</option>
            <option value='Bank transfer' ".($order['payment_method'] == 'Bank transfer' ? 'selected' : '').">Bank transfer</option>
          </select>
        </td>";
      }

      // Actions
	echo "<td rowspan='{$rowspan}'>
        <input type='hidden' name='order_id' value='{$order['id']}'>
        <button type='submit' name='update_single_order' class='kb-btn-save'>Save
        </button>
      </td>";

      // Receipt Button
if (in_array($order['payment_status'], ['Canceled', 'Unpaid'])) {
    echo "<td rowspan='{$rowspan}'>
            <button type='button' onclick='alert(\"Receipt cannot be generated. Payment is either Unpaid or Canceled.\")' 
                    class='kb-btn-receipt-disabled'>
              Receipt
            </button>
          </td>";
      } else {
    echo "<td rowspan='{$rowspan}'>
            <a href='generate_invoice.php?order_id={$order['id']}' target='_blank'>
              <button type='button' class='kb-btn-receipt'>Receipt
              </button>
            </a>
          </td>";
      }
	  
	  echo "<td rowspan='{$rowspan}'>
    <form method='POST' action='orders.php' onsubmit=\"return confirm('Are you sure you want to remove this order?');\" style='margin:0'>
        <input type='hidden' name='delete_order_id' value='{$order['id']}'>
        <button type='submit' name='remove_order' class='kb-btn-remove'>Remove</button>
    </form>";

echo "</td>";
    }

    echo "</form>";
    echo "</tr>";
  }
}
?>
</tbody>

    </table>
  </div>
</form>


        <!-- Export CSV 
<?php if ($_SESSION['role'] === 'owner'): ?>
        <form method="POST" action="orders.php" class="export-form">
          <button type="submit" name="export_orders">Generate Orders Report (CSV)</button>
        </form>
	<?php endif; ?>
      </section>
	  -->

	  <section class="add-product-section">
<?php if ($_SESSION['role'] === 'owner'): ?>
<h3>Set or Update Prices</h3>
<div class="manage-forms-row">
  <form method="POST" action="orders.php" class="manage-form">
    <div class="manage-input-wrap">
      <label class="aog-label">Product</label>
      <select name="price_product">
        <?php
          $products = mysqli_query($conn, "SELECT * FROM products ORDER BY product_name ASC");
          while ($p = mysqli_fetch_assoc($products)) {
            echo "<option value='{$p['product_name']}'>{$p['product_name']}</option>";
          }
        ?>
      </select>
    </div>
    <div class="manage-input-wrap">
      <label class="aog-label">Size</label>
      <select name="price_size">
        <?php
          $sizes = mysqli_query($conn, "SELECT * FROM sizes ORDER BY size_label ASC");
          while ($s = mysqli_fetch_assoc($sizes)) {
            echo "<option value='{$s['size_label']}'>{$s['size_label']}</option>";
          }
        ?>
      </select>
    </div>
    <div class="manage-input-wrap" style="max-width:140px">
      <label class="aog-label">Price (₱)</label>
      <input type="number" name="unit_price" step="0.01" required placeholder="0.00" min="0" class="kb-input">
    </div>
    <button type="submit" name="add_price" class="kb-btn-save-price">Save Price</button>
  </form>
</div>
<?php endif; ?>
</section>
    </div>
  </div>
</div>


<script src="https://unpkg.com/phosphor-icons"></script>

<?php
// Pre-render product and size options for JS use
$prodOpts = '<option value="">Select Product</option>';
$pq2 = mysqli_query($conn, "SELECT * FROM products ORDER BY product_name ASC");
while ($p2 = mysqli_fetch_assoc($pq2)) {
    $v = htmlspecialchars($p2['product_name'], ENT_QUOTES);
    $prodOpts .= "<option value=\"{$v}\">{$v}</option>";
}

$sizeOpts = '<option value="">Select Size</option>';
$sq2 = mysqli_query($conn, "SELECT * FROM sizes ORDER BY size_label ASC");
while ($s2 = mysqli_fetch_assoc($sq2)) {
    $v = htmlspecialchars($s2['size_label'], ENT_QUOTES);
    $sizeOpts .= "<option value=\"{$v}\">{$v}</option>";
}
?>

<script>
// Pre-rendered options from PHP — no PHP inside JS template literals
const productOptions = <?= json_encode($prodOpts) ?>;
const sizeOptions    = <?= json_encode($sizeOpts) ?>;

function addRow() {
  const container = document.getElementById('product-rows');

  const newRow = document.createElement('div');
  newRow.className = 'product-row';

  newRow.innerHTML = `
    <div class="aog-field">
      <label class="aog-label-sm">Product</label>
      <select name="product_name[]" required class="kb-input">${productOptions}</select>
    </div>
    <div class="aog-field">
      <label class="aog-label-sm">Size</label>
      <select name="size[]" required class="kb-input">${sizeOptions}</select>
    </div>
    <div class="aog-field">
      <label class="aog-label-sm">Quantity</label>
      <input type="number" name="quantity[]" required class="kb-input" min="1" placeholder="0">
    </div>
    <div class="aog-field" style="align-self:flex-end">
      <button type="button" class="kb-btn-remove-row" onclick="removeRow(this)">✕</button>
    </div>
  `;
  container.appendChild(newRow);
}

function removeRow(button) {
  const rows = document.querySelectorAll('.product-row');
  if (rows.length > 1) {
    button.closest('.product-row').remove();
  }
}
</script>

<script src="js/idle.js"></script>

</body>
</html>
