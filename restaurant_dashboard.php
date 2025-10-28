<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check: ตรวจสอบว่าเป็นผู้ใช้งานบทบาท 'Restaurant'
if ($_SESSION['user_role'] != 'Restaurant' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php"); // <<< แก้ไขจุดที่ 1: ชี้ไปที่ไฟล์ล็อกอินหลัก
    exit();
}

$restaurant_user_id = $_SESSION['user_id'];
$restaurant_id = null;
$error_message = '';
$success_message = '';
$debug_message = ''; 
$edit_item = null; // สำหรับเมนูที่ต้องการแก้ไข

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { 
    die("Database Connection Failed: " . $conn->connect_error); 
}

// 2. ดึง ID ร้านอาหารที่เชื่อมโยงกับผู้ใช้งานนี้
// *** ตรวจสอบคอลัมน์: ใช้ 'manager_user_id' ตามโค้ดต้นฉบับของคุณ ***
$stmt_res = $conn->prepare("SELECT restaurant_id, name FROM Restaurant WHERE manager_user_id = ?"); 
if (!$stmt_res) { die("Prepare Restaurant ID Query Failed: " . $conn->error); }
$stmt_res->bind_param("i", $restaurant_user_id);
$stmt_res->execute();
$result_res = $stmt_res->get_result();
if ($row = $result_res->fetch_assoc()) {
    $restaurant_id = $row['restaurant_id'];
    $restaurant_name = $row['name'];
}
$stmt_res->close();

// *** ส่วน Debug: ตรวจสอบว่าได้ Restaurant ID หรือไม่ ***
if (!$restaurant_id) {
    $debug_message = "❌ **ข้อผิดพลาดร้ายแรง:** ไม่พบ Restaurant ID ที่เชื่อมโยงกับ User ID: **{$restaurant_user_id}** (โปรดตรวจสอบตาราง `Restaurant`)";
} else {
    $debug_message = "✅ **Restaurant ID ที่ใช้งาน:** **{$restaurant_id}** ({$restaurant_name})";
}
// *******************************************************

// --- NEW PHP LOGIC: เพิ่มเมนูเริ่มต้นอัตโนมัติ (เฉพาะเมื่อร้านค้านั้นยังไม่มีเมนูเลย) ---
if ($restaurant_id) {
    // ตรวจสอบว่ามีเมนูของร้านนี้อยู่แล้วหรือไม่
    $stmt_check = $conn->prepare("SELECT COUNT(*) FROM MenuItem WHERE restaurant_id = ?");
    $stmt_check->bind_param("i", $restaurant_id);
    $stmt_check->execute();
    $count_row = $stmt_check->get_result()->fetch_row();
    $menu_count = $count_row[0];
    $stmt_check->close();

    // ถ้าไม่มีเมนูเลย ให้เพิ่มเมนูเริ่มต้น
    if ($menu_count == 0) {
        $default_menus = [
            [
                'name' => 'Green Curry', 
                'price' => 120.00, 
                'description' => 'แกงเขียวหวานรสเข้มข้น หอมกะทิและใบโหระพา', 
                'image_url' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQHds5Udo06toWjsRQiEybmlW6ztGIE3skfXA&s'
            ],
            [
                'name' => 'Pad Thai', 
                'price' => 100.00, 
                'description' => 'ผัดไทยกุ้งสด เส้นเหนียวนุ่ม รสชาติกลมกล่อม', 
                'image_url' => 'https://upload.wikimedia.org/wikipedia/commons/3/39/Phat_Thai_kung_Chang_Khien_street_stall.jpg'
            ]
        ];

        $stmt_insert = $conn->prepare("INSERT INTO MenuItem (restaurant_id, name, price, description, image_url) VALUES (?, ?, ?, ?, ?)");
        
        foreach ($default_menus as $menu) {
            $stmt_insert->bind_param("isdss", $restaurant_id, $menu['name'], $menu['price'], $menu['description'], $menu['image_url']);
            $stmt_insert->execute();
        }
        $stmt_insert->close();
        
        // กำหนดข้อความสำเร็จหลังการเพิ่มอัตโนมัติ
        $success_message = "✅ เพิ่มรายการอาหารเริ่มต้น 2 รายการ (Green Curry และ Pad Thai) ให้กับร้านค้าของคุณแล้ว!";
    }
}
// ------------------------------------------------------------------------------------------------------------------


// --- PHP LOGIC: ส่วน A: จัดการ CRUD เมนู ---
if ($restaurant_id && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action == 'add' || $action == 'edit_submit') {
        $name = trim($_POST['name']);
        $price = (float)$_POST['price'];
        $description = trim($_POST['description']);
        $image_url = trim($_POST['image_url']);

        if (empty($name) || $price <= 0) {
            $error_message = "กรุณากรอกชื่อเมนูและราคาให้ถูกต้อง";
        } else {
            if ($action == 'add') {
                $stmt = $conn->prepare("INSERT INTO MenuItem (restaurant_id, name, price, description, image_url) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("isdss", $restaurant_id, $name, $price, $description, $image_url);
                if ($stmt->execute()) { $success_message = "✅ เพิ่มเมนู '{$name}' สำเร็จแล้ว!"; } 
                else { $error_message = "⚠️ ข้อผิดพลาดในการเพิ่มเมนู: " . $stmt->error; }
            } elseif ($action == 'edit_submit' && isset($_POST['menu_item_id'])) {
                $menu_item_id = (int)$_POST['menu_item_id'];
                $stmt = $conn->prepare("UPDATE MenuItem SET name = ?, price = ?, description = ?, image_url = ? WHERE menu_item_id = ? AND restaurant_id = ?");
                $stmt->bind_param("sdsisi", $name, $price, $description, $image_url, $menu_item_id, $restaurant_id);
                if ($stmt->execute()) { $success_message = "✅ แก้ไขเมนู '{$name}' สำเร็จแล้ว!"; } 
                else { $error_message = "⚠️ ข้อผิดพลาดในการแก้ไขเมนู: " . $stmt->error; }
            }
            if(isset($stmt)) $stmt->close();
            // Redirect เพื่อล้าง POST และทำให้ URL สะอาด
            if (!empty($success_message)) {
                header("Location: restaurant_dashboard.php?success=" . urlencode($success_message) . "#menu");
                exit();
            }
        }
    }

    elseif ($action == 'delete' && isset($_POST['menu_item_id'])) {
        $menu_item_id = (int)$_POST['menu_item_id'];
        $stmt = $conn->prepare("DELETE FROM MenuItem WHERE menu_item_id = ? AND restaurant_id = ?");
        $stmt->bind_param("ii", $menu_item_id, $restaurant_id);
        if ($stmt->execute()) { $success_message = "✅ ลบเมนูสำเร็จแล้ว!"; } 
        else { $error_message = "⚠️ ลบเมนูไม่สำเร็จ: อาจมีออเดอร์ที่ใช้เมนูนี้อยู่ (" . $stmt->error . ")"; }
        $stmt->close();
        // Redirect เพื่อล้าง POST
        if (!empty($success_message)) {
            header("Location: restaurant_dashboard.php?success=" . urlencode($success_message) . "#menu");
            exit();
        }
    }
}

// --- PHP LOGIC: ส่วน B: จัดการ GET Edit และ Update สถานะออเดอร์ ---

// 1. จัดการ GET Action (เพื่อดึงข้อมูลเมนูมาแก้ไข)
if ($restaurant_id && $_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $menu_item_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT menu_item_id, name, price, description, image_url FROM MenuItem WHERE menu_item_id = ? AND restaurant_id = ?");
    $stmt->bind_param("ii", $menu_item_id, $restaurant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $edit_item = $result->fetch_assoc();
    $stmt->close();
    
    if (!$edit_item) { 
        $error_message = "ไม่พบรายการเมนูที่ต้องการแก้ไข"; 
    }
}

// 2. จัดการอัปเดตสถานะออเดอร์
if ($restaurant_id && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $order_id_update = (int)$_POST['order_id'];
    $new_status_raw = trim(strtoupper($_POST['new_status'])); // รับค่าและแปลงเป็นตัวพิมพ์ใหญ่

    // *** ตรวจสอบสถานะที่ถูกต้อง (รวม READY_FOR_PICKUP) ***
    $valid_statuses = ['PREPARING', 'READY_FOR_PICKUP', 'DELIVERED', 'CANCELLED'];

    $new_status = null; 
    if (in_array($new_status_raw, $valid_statuses)) {
        $new_status = $new_status_raw;
    } else {
        $error_message = "⚠️ สถานะที่ส่งมา ({$new_status_raw}) ไม่ถูกต้อง! กรุณาเลือกสถานะที่กำหนดเท่านั้น";
        goto end_update_logic; 
    }
    // ******************************************************

    // เพิ่มเงื่อนไขป้องกัน: ห้ามเปลี่ยนสถานะเป็น READY_FOR_PICKUP ถ้าสถานะเดิมคือ DELIVERED หรือ CANCELLED
    // หรือถ้าสถานะเดิมเป็น PICKING_UP/ON_DELIVERY (เพราะไรเดอร์รับงานไปแล้ว)
    $stmt_get_status = $conn->prepare("SELECT status FROM `Order` WHERE order_id = ? AND restaurant_id = ?");
    $stmt_get_status->bind_param("ii", $order_id_update, $restaurant_id);
    $stmt_get_status->execute();
    $current_status = $stmt_get_status->get_result()->fetch_assoc()['status'] ?? null;
    $stmt_get_status->close();

    if (in_array(strtoupper($current_status), ['PICKING_UP', 'ON_DELIVERY', 'DELIVERED', 'CANCELLED']) && $new_status == 'READY_FOR_PICKUP') {
        $error_message = "⚠️ ไม่สามารถเปลี่ยนสถานะเป็น 'พร้อมส่งมอบให้ไรเดอร์' ได้ เนื่องจากสถานะปัจจุบันคือ '{$current_status}' (ไรเดอร์กำลังดำเนินการแล้ว)";
        goto end_update_logic;
    }
    
    $stmt_update = $conn->prepare("UPDATE `Order` SET status = ? WHERE order_id = ? AND restaurant_id = ?");
    $stmt_update->bind_param("sii", $new_status, $order_id_update, $restaurant_id); 
    
    if ($stmt_update->execute()) {
        $success_message = "✅ อัปเดตสถานะออเดอร์ #{$order_id_update} เป็น '{$new_status}' สำเร็จ";
        // Redirect เพื่อล้าง POST และแสดงข้อความสำเร็จ
        header("Location: restaurant_dashboard.php?success=" . urlencode($success_message));
        exit();
    } else {
        $error_message = "⚠️ ข้อผิดพลาดในการอัปเดตสถานะ: " . $stmt_update->error; 
    }
    $stmt_update->close();
}
end_update_logic:

// ดึงข้อความ success จาก URL หากมีการ Redirect จาก POST
if (isset($_GET['success'])) {
    $success_message = htmlspecialchars($_GET['success']);
}


// --- PHP LOGIC: ส่วน C: ดึงข้อมูลเพื่อแสดงผล ---

$orders = [];
$menu_items = [];

if ($restaurant_id) {
    // 1. ดึงรายการออเดอร์ทั้งหมดของร้าน 
    $sql_orders = "SELECT 
                    o.order_id, 
                    o.order_time, 
                    o.total_amount, 
                    o.status,
                    c.name AS customer_name,
                    ca.address_detail AS delivery_address
                FROM `Order` o
                JOIN Customer c ON o.customer_id = c.customer_id
                LEFT JOIN CustomerAddress ca ON o.delivery_address_id = ca.address_id 
                WHERE o.restaurant_id = ?
                ORDER BY o.order_id DESC";

    $stmt_orders = $conn->prepare($sql_orders);
    if (!$stmt_orders) { die("Prepare Order Query Failed: " . $conn->error); }
    $stmt_orders->bind_param("i", $restaurant_id);
    $stmt_orders->execute();
    $orders = $stmt_orders->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_orders->close();
    
    // 2. ดึงรายการเมนูทั้งหมดของร้าน (สำหรับแสดงผล Card View)
    $stmt_menu = $conn->prepare("SELECT menu_item_id, name, price, description, image_url FROM MenuItem WHERE restaurant_id = ? ORDER BY menu_item_id ASC");
    $stmt_menu->bind_param("i", $restaurant_id);
    $stmt_menu->execute();
    $menu_items = $stmt_menu->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_menu->close();
}

$conn->close();

/**
 * ฟังก์ชันช่วยในการแสดงผลสถานะให้สวยงาม
 */
function get_status_badge_rest($status) {
    switch (strtoupper($status)) {
        case 'PENDING': return '<span style="background-color: #ffc107; color: #333; padding: 5px 10px; border-radius: 5px; font-weight: bold;">รอดำเนินการ</span>';
        case 'PREPARING': return '<span style="background-color: #007bff; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังเตรียม</span>';
        case 'READY_FOR_PICKUP': return '<span style="background-color: #4CAF50; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">พร้อมส่งมอบให้ไรเดอร์</span>'; 
        case 'PICKING_UP': return '<span style="background-color: #17a2b8; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">ไรเดอร์กำลังไปรับ</span>'; 
        case 'ON_DELIVERY': return '<span style="background-color: #ff8a65; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังจัดส่ง</span>'; 
        case 'DELIVERED': return '<span style="background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">สำเร็จ (ส่งมอบแล้ว)</span>';
        case 'CANCELLED': return '<span style="background-color: #dc3545; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">ยกเลิก</span>';
        default: return '<span style="background-color: #6c757d; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">' . htmlspecialchars($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>แดชบอร์ดร้านอาหาร</title>
    <style>
        /* CSS: ใช้สไตล์ที่คุณส่งมา */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #ff9800; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 1200px; margin: 35px auto; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #00b14f; padding-bottom: 10px; margin-top: 30px; }
        
        /* Alerts and Debug */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
        .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .debug { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; background-color: #e3f2fd; color: #1e88e5; border: 1px solid #bbdefb; }

        /* Order Table */
        .order-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .order-table th, .order-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        .order-table th { background-color: #ffeedd; color: #333; font-weight: 600; }
        .order-table tr:hover { background-color: #fff9e6; }
        .order-table select { padding: 8px; border-radius: 5px; border: 1px solid #ccc; }
        .order-table button { background-color: #4CAF50; color: white; padding: 8px 12px; border: none; border-radius: 5px; cursor: pointer; }
        
        /* Menu Management Form Styling */
        .menu-form { background-color: #f0f8ff; padding: 20px; border-radius: 8px; margin-bottom: 30px; border: 1px solid #bbdefb; }
        .menu-form label { display: block; margin-top: 10px; font-weight: bold; color: #555; }
        .menu-form input[type="text"], .menu-form input[type="number"], .menu-form textarea {
            width: 100%; padding: 10px; margin-top: 5px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 5px; box-sizing: border-box;
        }
        .menu-form button {
            background-color: #00b14f; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-weight: bold; transition: background-color 0.2s;
        }
        .menu-form button:hover { background-color: #008f3f; }
        .cancel-btn { background-color: #f44336; margin-left: 10px; text-decoration: none; padding: 10px 20px; border-radius: 5px; font-weight: bold; color: white; }
        .cancel-btn:hover { background-color: #d32f2f; }

        /* Menu Grid Layout (Card View) */
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }
        .menu-card {
            background: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            transition: transform 0.2s;
        }
        .menu-card:hover { transform: translateY(-5px); box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1); }
        .menu-card img { width: 100%; height: 200px; object-fit: cover; border-bottom: 1px solid #eee; }
        .card-content { padding: 15px; }
        .card-content h4 { margin-top: 0; margin-bottom: 5px; color: #ff5722; font-size: 1.3em; }
        .card-content p.price { font-size: 1.2em; color: #008f3f; font-weight: bold; margin-bottom: 10px; }
        .card-content p.desc { font-size: 0.9em; color: #666; margin-bottom: 15px; height: 40px; overflow: hidden; }
        .card-actions { display: flex; justify-content: space-between; padding-top: 10px; border-top: 1px dashed #eee; }
        .card-actions a, .card-actions button { padding: 8px 12px; border: none; border-radius: 5px; cursor: pointer; text-decoration: none; color: white; font-size: 0.9em; flex-grow: 1; text-align: center; }
        .card-actions a.edit-btn { background-color: #1a73e8; margin-right: 5px; }
        .card-actions button.delete-btn { background-color: #f44336; margin-left: 5px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📊 แดชบอร์ดร้านอาหาร</h1>
        <div>
            <a href="restaurant_dashboard.php#menu">🍽️ จัดการเมนู</a>
            <a href="login_register.php?logout=true">🚪 ออกจากระบบ</a> </div>
    </div>
    
    <div class="container">

        <?php if (!empty($debug_message)): ?>
            <div class="debug"><?php echo $debug_message; ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <h2>รายการออเดอร์ทั้งหมด</h2>

        <?php if (!$restaurant_id): ?>
             <p style="text-align: center; color: red;">ไม่สามารถแสดงรายการออเดอร์ได้เนื่องจากไม่พบ Restaurant ID ที่เชื่อมโยง</p>
        <?php elseif (empty($orders)): ?>
            <p style="text-align: center; color: #555; font-size: 1.1em;">📣 ยังไม่มีออเดอร์เข้ามาในขณะนี้</p>
        <?php else: ?>
            <table class="order-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>เวลาสั่ง</th>
                        <th>ลูกค้า</th>
                        <th>ที่อยู่จัดส่ง</th>
                        <th>ยอดรวม</th>
                        <th>สถานะปัจจุบัน</th>
                        <th>ดำเนินการ</th>
                        <th>รายละเอียด</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>#<?php echo htmlspecialchars($order['order_id']); ?></td>
                            <td><?php echo htmlspecialchars($order['order_time']); ?></td>
                            <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                            <td><?php echo htmlspecialchars($order['delivery_address'] ?? 'ไม่พบที่อยู่'); ?></td>
                            <td><?php echo number_format($order['total_amount'], 2); ?> บาท</td>
                            <td><?php echo get_status_badge_rest($order['status']); ?></td>
                            <td>
                                <form method="POST" action="restaurant_dashboard.php" style="margin: 0; display: flex; gap: 5px;">
                                    <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                                    <select name="new_status">
                                        <option value="PREPARING" <?php echo (strtoupper($order['status']) == 'PREPARING') ? 'selected' : ''; ?>>กำลังเตรียม</option>
                                        
                                        <option value="READY_FOR_PICKUP" <?php echo (strtoupper($order['status']) == 'READY_FOR_PICKUP') ? 'selected' : ''; ?>>พร้อมส่งมอบให้ไรเดอร์</option>
                                        
                                        <option value="DELIVERED" <?php echo (strtoupper($order['status']) == 'DELIVERED') ? 'selected' : ''; ?>>สำเร็จ</option>
                                        <option value="CANCELLED" <?php echo (strtoupper($order['status']) == 'CANCELLED') ? 'selected' : ''; ?>>ยกเลิก</option>
                                    </select>
                                    <button type="submit" name="update_status">อัปเดต</button>
                                </form>
                            </td>
                            <td>
                                <a href="restaurant_order_details.php?order_id=<?php echo $order['order_id']; ?>">ดูรายละเอียด</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>


        <hr style="margin-top: 50px; border-color: #ff9800;">

        <a id="menu"></a>
        <h2>🍽️ จัดการเมนูอาหาร</h2>

        <?php if ($restaurant_id): ?>
        
        <h2><?php echo $edit_item ? '✏️ แก้ไขเมนู' : '+ เพิ่มเมนูใหม่'; ?></h2>
        
        <form method="POST" action="restaurant_dashboard.php#menu" class="menu-form">
            <?php if ($edit_item): ?>
                <input type="hidden" name="action" value="edit_submit">
                <input type="hidden" name="menu_item_id" value="<?php echo htmlspecialchars($edit_item['menu_item_id']); ?>">
            <?php else: ?>
                <input type="hidden" name="action" value="add">
            <?php endif; ?>

            <label for="name">ชื่อเมนู:</label>
            <input type="text" name="name" required value="<?php echo htmlspecialchars($edit_item['name'] ?? ''); ?>">

            <label for="price">ราคา (บาท):</label>
            <input type="number" name="price" step="0.01" min="0" required value="<?php echo htmlspecialchars($edit_item['price'] ?? ''); ?>">

            <label for="description">รายละเอียด:</label>
            <textarea name="description" rows="3"><?php echo htmlspecialchars($edit_item['description'] ?? ''); ?></textarea>
            
            <label for="image_url">URL รูปภาพ (Image URL):</label>
            <input type="text" name="image_url" placeholder="เช่น https://yourimage.com/dish.jpg" value="<?php echo htmlspecialchars($edit_item['image_url'] ?? ''); ?>">

            <button type="submit"><?php echo $edit_item ? 'บันทึกการแก้ไข' : 'เพิ่มเมนู'; ?></button>
            <?php if ($edit_item): ?>
                <a href="restaurant_dashboard.php#menu" class="cancel-btn">ยกเลิก</a>
            <?php endif; ?>
        </form>

        <hr>
        
        <h3>รายการเมนูทั้งหมด</h3>

        <?php if (empty($menu_items)): ?>
            <p style="text-align: center; color: #555; font-size: 1.1em; padding: 30px; border: 1px dashed #ccc; border-radius: 8px;">📣 ยังไม่มีรายการอาหารในเมนู กรุณาใช้ฟอร์มด้านบนเพื่อเพิ่มเมนู หรือโหลดหน้านี้อีกครั้งเพื่อใช้เมนูเริ่มต้น</p>
        <?php else: ?>
            <div class="menu-grid">
                <?php foreach ($menu_items as $item): ?>
                    <div class="menu-card">
                        <img src="<?php echo htmlspecialchars($item['image_url'] ?? 'placeholder_food.jpg'); ?>" 
                             onerror="this.onerror=null;this.src='placeholder_food.jpg';" 
                             alt="<?php echo htmlspecialchars($item['name']); ?>">
                        <div class="card-content">
                            <h4><?php echo htmlspecialchars($item['name']); ?></h4>
                            <p class="price"><?php echo number_format($item['price'], 2); ?> บาท</p>
                            <p class="desc"><?php echo htmlspecialchars($item['description'] ?? 'ไม่มีรายละเอียด'); ?></p>
                            <div class="card-actions">
                                <a href="restaurant_dashboard.php?action=edit&id=<?php echo $item['menu_item_id']; ?>#menu" class="edit-btn">แก้ไข</a>
                                <form method="POST" action="restaurant_dashboard.php#menu" style="display: inline-block; flex-grow: 1;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="menu_item_id" value="<?php echo $item['menu_item_id']; ?>">
                                    <button type="submit" class="delete-btn" onclick="return confirm('คุณต้องการลบเมนู <?php echo htmlspecialchars($item['name']); ?> หรือไม่?');">ลบ</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <?php else: ?>
            <p style="text-align: center; color: red;">ไม่สามารถจัดการเมนูได้เนื่องจากไม่พบ Restaurant ID ที่เชื่อมโยง</p>
        <?php endif; ?>


    </div>
</body>
</html>