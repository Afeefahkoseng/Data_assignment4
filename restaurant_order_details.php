<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check: ตรวจสอบว่าเป็นผู้ใช้งานบทบาท 'Restaurant'
if ($_SESSION['user_role'] != 'Restaurant' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}

$restaurant_user_id = $_SESSION['user_id'];
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$restaurant_id = null;
$order_data = null;
$order_details = [];

if ($order_id == 0) {
    die("Error: ไม่พบ Order ID ที่ต้องการดู");
}

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { 
    die("Database Connection Failed: " . $conn->connect_error); 
}

// 2. ดึง ID ร้านอาหารที่เชื่อมโยงกับผู้ใช้งานนี้
$stmt_res = $conn->prepare("SELECT restaurant_id FROM Restaurant WHERE manager_user_id = ?");
$stmt_res->bind_param("i", $restaurant_user_id);
$stmt_res->execute();
$result_res = $stmt_res->get_result();
if ($row = $result_res->fetch_assoc()) {
    $restaurant_id = $row['restaurant_id'];
}
$stmt_res->close();

if (!$restaurant_id) {
    die("Error: ไม่พบร้านค้าที่เชื่อมโยงกับบัญชีผู้ใช้งานนี้");
}


// 3. ดึงข้อมูลหลักของ Order พร้อมข้อมูลลูกค้า (ใช้ JOIN กับ CustomerAddress)
$sql_order = "SELECT 
                o.order_id, 
                o.order_time, 
                o.total_amount, 
                o.status, 
                c.name AS customer_name,
                ca.address_detail AS customer_address
              FROM `Order` o
              JOIN Customer c ON o.customer_id = c.customer_id
              LEFT JOIN CustomerAddress ca ON c.customer_id = ca.customer_id 
              WHERE o.order_id = ? AND o.restaurant_id = ?"; // ตรวจสอบ ID ร้านค้าเพื่อความปลอดภัย

$stmt = $conn->prepare($sql_order);
if (!$stmt) { die("Prepare Order Query Failed: " . $conn->error); }
$stmt->bind_param("ii", $order_id, $restaurant_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $order_data = $row;
}
$stmt->close();

if (!$order_data) {
    die("Error: ไม่พบ Order นี้ หรือ Order นี้ไม่ใช่ของร้านคุณ");
}

// 4. ดึงรายละเอียดสินค้าใน Order นั้น (OrderDetail)
$sql_details = "SELECT 
                    od.quantity, 
                    od.notes,
                    mi.name AS menu_item_name,
                    mi.price
                FROM OrderDetail od
                JOIN MenuItem mi ON od.menu_item_id = mi.menu_item_id
                WHERE od.order_id = ?";
$stmt_detail = $conn->prepare($sql_details);
if (!$stmt_detail) { die("Prepare Order Detail Query Failed: " . $conn->error); }
$stmt_detail->bind_param("i", $order_id);
$stmt_detail->execute();
$result_detail = $stmt_detail->get_result();
while ($row = $result_detail->fetch_assoc()) {
    $order_details[] = $row;
}
$stmt_detail->close();
$conn->close();

/**
 * ฟังก์ชันช่วยในการแสดงผลสถานะให้สวยงาม
 */
function get_status_badge_res_detail($status) {
    switch (strtoupper($status)) {
        case 'PENDING': return '<span style="background-color: #ffc107; color: #333; padding: 5px 10px; border-radius: 5px; font-weight: bold;">รอดำเนินการ</span>';
        case 'PREPARING': return '<span style="background-color: #007bff; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังเตรียม</span>';
        // *** แก้ไข: ใช้ PICKED_UP แทน DELIVERING ***
        case 'PICKED_UP': return '<span style="background-color: #17a2b8; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">ส่งมอบให้ไรเดอร์แล้ว</span>';
        // *** แก้ไข: ใช้ DELIVERED แทน COMPLETED ***
        case 'DELIVERED': return '<span style="background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">สำเร็จ (ส่งมอบแล้ว)</span>';
        case 'CANCELLED': return '<span style="background-color: #dc3545; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">ยกเลิก</span>';
        default: return '<span style="background-color: #6c757d; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">' . htmlspecialchars($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>รายละเอียด Order #<?php echo $order_id; ?> (ร้านค้า)</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #fff3e0; margin: 0; padding: 0; }
        .header { background-color: #ff9800; color: white; padding: 15px 40px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header a { color: white; text-decoration: none; font-weight: 600; }
        .container { max-width: 1000px; margin: 30px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 0 20px rgba(0, 0, 0, 0.05); }
        h2 { color: #e65100; border-bottom: 2px solid #ffcc80; padding-bottom: 10px; }
        .order-summary { display: flex; justify-content: space-between; margin-bottom: 20px; background-color: #fff8e1; padding: 15px; border-radius: 8px; border: 1px solid #ffecb3; }
        .order-summary div { flex: 1; min-width: 200px; }
        .order-summary strong { color: #e65100; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
        th { background-color: #ffecb3; color: #e65100; }
        .total-row { font-weight: bold; background-color: #fff8e1; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📦 รายละเอียด Order #<?php echo $order_id; ?></h1>
        <a href="restaurant_dashboard.php">ย้อนกลับไปแดชบอร์ด</a>
    </div>
    <div class="container">
        <h2>สรุปรายการ</h2>

        <div class="order-summary">
            <div>
                <strong>ลูกค้า:</strong> <?php echo htmlspecialchars($order_data['customer_name']); ?><br>
                <strong>Order ID:</strong> #<?php echo $order_id; ?><br>
                <strong>เวลาสั่งซื้อ:</strong> <?php echo htmlspecialchars($order_data['order_time']); ?><br>
            </div>
            <div>
                <strong>ที่อยู่จัดส่ง:</strong> <span style="color: #d32f2f;"><?php echo htmlspecialchars($order_data['customer_address'] ?? 'ไม่พบที่อยู่'); ?></span><br>
                <strong>สถานะ:</strong> <?php echo get_status_badge_res_detail($order_data['status']); ?><br>
                <strong>ยอดรวมทั้งหมด:</strong> <span style="font-size: 1.2em; color: #d32f2f;"><?php echo number_format($order_data['total_amount'], 2); ?> บาท</span>
            </div>
        </div>

        <h3>รายการสินค้าที่สั่งซื้อ</h3>
        <table>
            <thead>
                <tr>
                    <th>รายการอาหาร</th>
                    <th>ราคา/หน่วย</th>
                    <th>จำนวน</th>
                    <th>ราคารวม</th>
                    <th>รายละเอียดเพิ่มเติม (Note)</th>
                </tr>
            </thead>
            <tbody>
                <?php $subtotal = 0; ?>
                <?php foreach ($order_details as $detail): ?>
                    <?php $item_total = $detail['price'] * $detail['quantity']; $subtotal += $item_total; ?>
                    <tr>
                        <td><?php echo htmlspecialchars($detail['menu_item_name']); ?></td>
                        <td><?php echo number_format($detail['price'], 2); ?> บาท</td>
                        <td><?php echo $detail['quantity']; ?></td>
                        <td><?php echo number_format($item_total, 2); ?> บาท</td>
                        <td><?php echo !empty($detail['notes']) ? htmlspecialchars($detail['notes']) : '-'; ?></td> 
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td colspan="3" style="text-align: right;">รวมยอดสินค้า:</td>
                    <td colspan="2"><?php echo number_format($subtotal, 2); ?> บาท</td>
                </tr>
            </tbody>
        </table>
    </div>
</body>
</html>