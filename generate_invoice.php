<?php
session_start();
ob_start(); // Prevent any output before PDF is sent

require_once __DIR__ . '/vendor/autoload.php';
include 'db.php';

if (!isset($_GET['order_id'])) {
    die("Order ID not provided.");
}

$order_id = $_GET['order_id'];

// Fetch order info
$stmt = $conn->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$order_result = $stmt->get_result();
$order = $order_result->fetch_assoc();

if (!$order) {
    die("Order not found.");
}

$order_no = $order['order_no'];

// Fetch order items
$item_stmt = $conn->prepare("SELECT * FROM order_items WHERE order_no = ?");
$item_stmt->bind_param("s", $order_no);
$item_stmt->execute();
$items_result = $item_stmt->get_result();

$items_html = "";
while ($item = $items_result->fetch_assoc()) {
    $items_html .= "
        <tr>
            <td>{$item['product_name']}</td>
            <td>{$item['size']}</td>
            <td align='center'>{$item['quantity']}</td>
            <td align='right'>₱" . number_format($item['amount'], 2) . "</td>
        </tr>";
}

// --- SETUP TCPDF for Receipt Format ---
$receipt_width_mm = 100;
$receipt_height_mm = 200;

$pdf = new TCPDF('P', 'mm', array($receipt_width_mm, $receipt_height_mm), true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(5, 5, 5);
$pdf->SetAutoPageBreak(true, 5);
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Kape Bella');
$pdf->SetTitle("Receipt - Order #{$order_no}");
$pdf->AddPage();
$pdf->SetFont('dejavusans', '', 10);

// Receipt HTML content
$html = '
<style>
    body { font-family: helvetica, sans-serif; font-size: 10pt; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
    .line {
        border-top: 1px dashed #000;
        margin: 10px 0 8px 0;
        height: 1px;
    }
    table {
        width: 100%;
        font-size: 10pt;
        border-collapse: collapse;
        margin-top: 5px;
    }
    th, td {
        padding: 2px 0;
    }
    .total-row td {
        border-top: 1px dashed #000;
        font-weight: bold;
        padding-top: 4px;
    }
</style>

<div class="center bold" style="font-size: 14pt;">RECEIPT</div>
<div class="line"></div>

<div class="center bold" style="font-size: 12pt;">Kapé Bella</div>

<div class="line"></div>

<p><strong>Order No:</strong> ' . $order['order_no'] . '<br>
<strong>Order Date:</strong> ' . $order['order_date'] . '</p>

<div class="line"></div>

<table>
    <thead>
        <tr>
            <th align="left">Product</th>
            <th align="left">Size</th>
            <th align="center">Qty</th>
            <th align="right">Amount</th>
        </tr>
    </thead>
    <tbody>
        ' . $items_html . '
        <tr class="total-row">
            <td colspan="3" align="right">Total:</td>
            <td align="right">₱' . number_format($order['total_amount'], 2) . '</td>
        </tr>
    </tbody>
</table>

<div class="line"></div>

<p><strong>Payment Method:</strong> ' . $order['payment_method'] . '<br>
<strong>Payment Date:</strong> ' . $order['payment_date'] . '</p>

<div class="line"></div>

<div class="center">— Kapé Bella —</div>
';

// Write and output the PDF
$pdf->writeHTML($html, true, false, true, false, '');

ob_end_clean(); // Clear buffer before sending PDF
$pdf->Output("receipt_{$order['order_no']}.pdf", 'I');
?>
