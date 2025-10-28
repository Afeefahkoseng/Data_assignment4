<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check: ตรวจสอบว่าเป็นผู้ใช้งานบทบาท 'Customer'
if ($_SESSION['user_role'] != 'Customer' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}

$customer_id = $_SESSION['user_id'];
$orders = [];
$message = '';

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { 
    die("Database Connection Failed: " . $conn->connect_error); 
}

// 2. จัดการการยกเลิกออเดอร์
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cancel_order'])) {
    $order_id_to_cancel = (int)$_POST['order_id'];
    
    // ดึงสถานะปัจจุบัน
    $stmt_check = $conn->prepare("SELECT status FROM `Order` WHERE order_id = ? AND customer_id = ?");
    $stmt_check->bind_param("ii", $order_id_to_cancel, $customer_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $order_row = $result_check->fetch_assoc();
    $stmt_check->close();

    // ตรวจสอบสถานะก่อนยกเลิก: ต้องเป็น PENDING เท่านั้น
    if ($order_row && strtoupper($order_row['status']) == 'PENDING') {
        
        $new_status = 'Cancelled';
        
        // อัปเดตสถานะเป็น CANCELLED
        $stmt_cancel = $conn->prepare("UPDATE `Order` SET status = ? WHERE order_id = ? AND customer_id = ?");
        if (!$stmt_cancel) { die("Prepare Cancel Query Failed: " . $conn->error); }
        
        $stmt_cancel->bind_param("sii", $new_status, $order_id_to_cancel, $customer_id);
        
        if ($stmt_cancel->execute()) {
             // Redirect เพื่อล้าง POST และแสดงข้อความ
             header("Location: customer_orders.php?cancel_success=1&order_id=" . $order_id_to_cancel);
             exit();
        } else {
            $message = "❌ เกิดข้อผิดพลาดในการยกเลิกออเดอร์: " . $stmt_cancel->error;
        }
        $stmt_cancel->close();
    } elseif ($order_row) {
        $message = "<div class='message-box warning'>⚠️ ไม่สามารถยกเลิกออเดอร์ #{$order_id_to_cancel} ได้ เนื่องจากสถานะเป็น **" . htmlspecialchars($order_row['status']) . "** แล้ว</div>";
    } else {
        $message = "<div class='message-box warning'>❌ ไม่พบออเดอร์ที่ต้องการยกเลิก</div>";
    }
}

// 3. จัดการแสดงข้อความแจ้งเตือน (กรณีเพิ่งสั่งซื้อเสร็จ หรือยกเลิก)
if (isset($_GET['order_success']) && $_GET['order_success'] == 1 && isset($_GET['order_id'])) {
    $order_id = intval($_GET['order_id']);
    $message = "<div class='message-box success'>🎉 สั่งซื้อสำเร็จ! ออเดอร์หมายเลข **#{$order_id}** กำลังรอการยืนยันจากร้านค้า</div>";
} elseif (isset($_GET['cancel_success']) && $_GET['cancel_success'] == 1 && isset($_GET['order_id'])) {
    $order_id = intval($_GET['order_id']);
    $message = "<div class='message-box success'>✅ ออเดอร์ #{$order_id} ถูกยกเลิกเรียบร้อยแล้ว</div>";
}


// 4. ดึงรายการออเดอร์ทั้งหมดของลูกค้า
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
if (!$stmt) { 
    $message = "❌ Database Error (Prepare): " . $conn->error;
} else {
    $stmt->bind_param("i", $customer_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $orders = $result->fetch_all(MYSQLI_ASSOC);
    } else {
        $message = "❌ Database Error (Execute): " . $stmt->error;
    }
    $stmt->close();
}

// 5. ฟังก์ชันช่วยในการแสดงผลสถานะให้สวยงาม
function get_status_badge_cust($status) {
    $status_upper = strtoupper(str_replace(' ', '_', $status)); 
    $badge = [
        'PENDING' => ['color' => '#f9c74f', 'text' => 'รอดำเนินการ'],
        'CONFIRMED' => ['color' => '#8fbc8f', 'text' => 'ร้านรับออเดอร์'],
        'PREPARING' => ['color' => '#43aa8b', 'text' => 'กำลังเตรียม'],
        'OUT_FOR_DELIVERY' => ['color' => '#277da1', 'text' => 'กำลังจัดส่ง'],
        'DELIVERED' => ['color' => '#00b14f', 'text' => 'จัดส่งสำเร็จ'],
        'CANCELLED' => ['color' => '#f94144', 'text' => 'ยกเลิกแล้ว'],
        'default' => ['color' => '#6d6d6d', 'text' => htmlspecialchars($status)]
    ];
    $s = $badge[$status_upper] ?? $badge['default'];
    return '<span style="background-color: ' . $s['color'] . '; color: white; padding: 6px 12px; border-radius: 20px; font-size: 0.9em; font-weight: bold; display: inline-block; min-width: 90px; text-align: center;">' . $s['text'] . '</span>';
}

// 6. คำนวณจำนวนสินค้าในตะกร้า (สำหรับ Header)
$cart_item_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_item_count += $item['quantity'];
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
    <title>รายการออเดอร์ของคุณ</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 1100px; margin: 35px auto; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #e0e0e0; padding-bottom: 10px; margin-top: 0; }
        
        .order-table { width: 100%; border-collapse: separate; border-spacing: 0; margin-top: 25px; }
        .order-table th, .order-table td { padding: 15px; text-align: left; vertical-align: middle; }
        .order-table th { background-color: #e6f7e8; color: #008f3f; font-weight: 700; border-bottom: 2px solid #c8e6c9; }
        .order-table tbody tr { border-bottom: 1px solid #f0f0f0; transition: background-color 0.3s; }
        .order-table tbody tr:hover { background-color: #f9f9f9; }
        
        .message-box { padding: 15px; margin-bottom: 25px; border-radius: 8px; font-weight: bold; font-size: 1.0em; }
        .success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .warning { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        
        .cancel-btn { 
            background-color: #ff5722; 
            color: white; 
            border: none; 
            padding: 8px 15px; 
            border-radius: 5px; 
            cursor: pointer; 
            font-weight: 600; 
            transition: background-color 0.2s;
        }
        .cancel-btn:hover { background-color: #e64a19; }
        .cancel-btn:disabled { background-color: #ccc; cursor: not-allowed; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🛒 ประวัติการสั่งซื้อ</h1>
        <div>
            <a href="customer_dashboard.php">🏠 หน้าหลัก</a>
            <a href="customer_profile.php">👤 ข้อมูลส่วนตัว</a>
            <a href="cart.php">ตะกร้า (<?php echo $cart_item_count; ?>)</a>
            <a href="logout.php">ออกจากระบบ</a>
        </div>
    </div>
    <div class="container">
        <h2>รายการออเดอร์ของคุณ</h2>
        
        <?php echo $message; // แสดงข้อความแจ้งเตือน (รวมถึงข้อความจาก POST/GET) ?>

        <?php if (count($orders) > 0): ?>
            <table class="order-table">
                <thead>
                    <tr>
                        <th style="width: 10%;">Order ID</th>
                        <th style="width: 25%;">ร้านอาหาร</th>
                        <th style="width: 20%;">เวลาสั่ง</th>
                        <th style="width: 15%;">ยอดรวม</th>
                        <th style="width: 15%;">สถานะ</th>
                        <th style="width: 15%;">ดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>#<?php echo htmlspecialchars($order['order_id']); ?></td>
                            <td><?php echo htmlspecialchars($order['restaurant_name']); ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($order['order_time'])); ?></td>
                            <td>**<?php echo number_format($order['total_amount'], 2); ?> บาท**</td>
                            <td><?php echo get_status_badge_cust($order['status']); ?></td>
                            
                            <td>
                                <?php if (strtoupper($order['status']) == 'PENDING'): ?>
                                    <form method="POST" action="customer_orders.php" onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะยกเลิกออเดอร์ #<?php echo $order['order_id']; ?>?');">
                                        <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                        <button type="submit" name="cancel_order" class="cancel-btn">ยกเลิก</button>
                                    </form>
                                <?php else: ?>
                                    <button disabled class="cancel-btn">ยกเลิกไม่ได้</button>
                                <?php endif; ?>
                            </td>

                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="message-box warning">
                <p>📣 ยังไม่มีประวัติการสั่งซื้อ</p>
                <a href="customer_dashboard.php" style="color: #856404; font-weight: normal; text-decoration: underline;">เริ่มสั่งอาหารเลย</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>