<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check
if ($_SESSION['user_role'] != 'Customer' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$orders = [];
$message = '';

// แสดงข้อความยืนยันการสั่งซื้อสำเร็จ
if (isset($_GET['checkout_success'])) {
    $order_id = htmlspecialchars($_GET['order_id']);
    $message = "✅ สั่งซื้อสำเร็จ! Order ID: **#{$order_id}** โปรดรอร้านค้าตอบรับ";
}

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { 
    die("Database Connection Failed: " . $conn->connect_error); 
}

// 2. ดึงประวัติการสั่งซื้อทั้งหมดของลูกค้า
// เชื่อมกับตาราง Restaurant เพื่อแสดงชื่อร้าน
$sql = "SELECT 
            o.order_id, 
            o.order_time, 
            o.total_amount, 
            o.status, 
            r.name AS restaurant_name
        FROM `Order` o
        JOIN Restaurant r ON o.restaurant_id = r.restaurant_id
        WHERE o.customer_id = ?
        ORDER BY o.order_time DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) { die("Prepare Order History Query Failed: " . $conn->error); }

$stmt->bind_param("i", $user_id);
if (!$stmt->execute()) { die("Execute Order History Query Failed: " . $stmt->error); }

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$stmt->close();
$conn->close();

/**
 * ฟังก์ชันช่วยในการแสดงผลสถานะให้สวยงาม
 */
function get_status_badge($status) {
    switch (strtoupper($status)) {
        case 'PENDING':
            return '<span style="background-color: #ffc107; color: #333; padding: 5px 10px; border-radius: 5px; font-weight: bold;">รอดำเนินการ</span>';
        case 'PREPARING':
            return '<span style="background-color: #007bff; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังเตรียม</span>';
        case 'DELIVERING':
            return '<span style="background-color: #17a2b8; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังจัดส่ง</span>';
        case 'COMPLETED':
            return '<span style="background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">สำเร็จ</span>';
        case 'CANCELLED':
            return '<span style="background-color: #dc3545; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">ยกเลิก</span>';
        default:
            return '<span style="background-color: #6c757d; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">' . htmlspecialchars($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>รายการสั่งซื้อ</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #e8f5e9; margin: 0; padding: 0; }
        .header { background-color: #4caf50; color: white; padding: 15px 40px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5em; }
        .header a { color: white; text-decoration: none; font-weight: 600; transition: color 0.3s; }
        .header a:hover { color: #c8e6c9; }
        .container { max-width: 1000px; margin: 30px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 0 20px rgba(0, 0, 0, 0.05); }
        h2 { color: #388e3c; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-top: 0; }
        .order-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .order-table th, .order-table td { border: 1px solid #ddd; padding: 15px; text-align: left; }
        .order-table th { background-color: #f1f8e9; color: #1b5e20; }
        .success-message { padding: 15px; margin-bottom: 20px; border-radius: 6px; font-weight: bold; background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .no-orders { padding: 30px; border: 1px dashed #388e3c; text-align: center; color: #388e3c; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🧾 รายการสั่งซื้อ</h1>
        <a href="customer_dashboard.php">กลับหน้าหลัก</a>
    </div>
    <div class="container">
        <h2>ประวัติการสั่งซื้อและสถานะออเดอร์</h2>
        
        <?php if (!empty($message)): ?>
            <div class="success-message"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if (count($orders) > 0): ?>
            <table class="order-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>ร้านอาหาร</th>
                        <th>เวลาสั่งซื้อ</th>
                        <th>ยอดรวม</th>
                        <th>สถานะ</th>
                        <th>ดูรายละเอียด</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>#<?php echo htmlspecialchars($order['order_id']); ?></td>
                            <td><?php echo htmlspecialchars($order['restaurant_name']); ?></td>
                            <td><?php echo htmlspecialchars($order['order_time']); ?></td>
                            <td><?php echo number_format($order['total_amount'], 2); ?> บาท</td>
                            <td><?php echo get_status_badge($order['status']); ?></td>
                            <td><a href="order_details.php?order_id=<?php echo $order['order_id']; ?>">ดูรายละเอียด</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="no-orders">
                <p>คุณยังไม่มีประวัติการสั่งซื้อ</p>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>