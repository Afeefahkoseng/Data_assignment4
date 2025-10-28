<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check: ตรวจสอบว่าเป็นผู้ใช้งานบทบาท 'Rider'
if ($_SESSION['user_role'] != 'Rider' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}

$rider_id = $_SESSION['user_id']; 
$error_message = '';
$success_message = '';
$user_name = "ไรเดอร์"; 

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { die("Database Connection Failed: " . $conn->connect_error); }

// 2. ดึงชื่อ Rider
$stmt = $conn->prepare("SELECT name FROM Rider WHERE rider_id = ?");
$stmt->bind_param("i", $rider_id); 
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $user_name = $row['name'];
}
$stmt->close();


// กำหนด Tab ปัจจุบัน
$current_tab = isset($_GET['tab']) ? $_GET['tab'] : 'available_jobs';
$current_tab = strtolower($current_tab);

// --- PHP LOGIC: การรับงาน (Accept Job) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'accept_job') {
    $order_id = (int)$_POST['order_id'];
    
    if ($order_id && $rider_id) {
        $new_status = 'PICKING_UP'; // สถานะเมื่อ Rider รับงานแล้ว
        
        // 1. แก้ไขเงื่อนไขสถานะ: เพิ่ม 'READY_FOR_PICKUP' ใน WHERE
        $stmt_accept = $conn->prepare("UPDATE `Order` SET rider_id = ?, status = ? WHERE order_id = ? AND rider_id IS NULL AND status IN ('PENDING', 'PREPARING', 'READY_FOR_PICKUP')");
        
        // 2. แก้ไข bind_param: เปลี่ยนจาก "sii" เป็น "isi" (Integer, String, Integer)
        $stmt_accept->bind_param("isi", $rider_id, $new_status, $order_id);

        if ($stmt_accept->execute()) { 
            if ($conn->affected_rows > 0) {
                // Success: Redirect ไปที่ Tab งานปัจจุบัน
                header("Location: rider_dashboard.php?tab=current_job&success=job_accepted");
                exit();
            } else {
                $error_message = "⚠️ ไม่สามารถรับงานได้: งานนี้อาจถูกรับไปแล้ว หรือสถานะไม่พร้อมรับ";
            }
        } else {
            $error_message = "⚠️ ข้อผิดพลาดในการอัปเดตฐานข้อมูล: " . $conn->error;
        }
        $stmt_accept->close();
    }
}

// --- PHP LOGIC: การจัดการสถานะงานที่รับแล้ว (เช่น Delivered) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_delivery_status') {
    $order_id = (int)$_POST['order_id'];
    $new_status = $_POST['new_status'];

    if ($order_id && $rider_id && $new_status) {
        // อัปเดตสถานะของงานที่ Rider คนนี้รับผิดชอบเท่านั้น
        $stmt_update = $conn->prepare("UPDATE `Order` SET status = ? WHERE order_id = ? AND rider_id = ?");
        // bind_param: "sii" (String, Integer, Integer) -> ถูกต้อง
        $stmt_update->bind_param("sii", $new_status, $order_id, $rider_id);
        
        if ($stmt_update->execute()) {
            // Redirect ไปที่ History ถ้าสถานะเป็น DELIVERED
             if ($new_status === 'DELIVERED') {
                header("Location: rider_dashboard.php?tab=history&success=delivery_completed");
            } else {
                header("Location: rider_dashboard.php?tab=current_job&success=status_updated");
            }
            exit();
        } else {
            $error_message = "⚠️ ข้อผิดพลาดในการอัปเดตสถานะ: " . $conn->error;
        }
        $stmt_update->close();
    }
}


// --- PHP LOGIC: ดึงข้อมูลเพื่อแสดงผลในแต่ละ Tab ---
$available_jobs = [];
$current_job = null; 
$history_jobs = [];

// 1. งานที่พร้อมรับ (Available Jobs)
if ($current_tab == 'available_jobs') {
    $sql_available = "SELECT 
        o.order_id, 
        r.name AS restaurant_name,
        ca.address_detail AS delivery_address,
        o.total_amount * 0.1 AS compensation, 
        o.status
    FROM `Order` o
    JOIN Restaurant r ON o.restaurant_id = r.restaurant_id
    LEFT JOIN CustomerAddress ca ON o.delivery_address_id = ca.address_id 
    WHERE o.rider_id IS NULL AND o.status IN ('PENDING', 'PREPARING', 'READY_FOR_PICKUP')
    ORDER BY o.order_time ASC"; // แก้ไข: เพิ่ม 'READY_FOR_PICKUP'

    $result_available = $conn->query($sql_available);
    $available_jobs = $result_available->fetch_all(MYSQLI_ASSOC);
}

// 2. งานที่รับแล้ว (Current Job)
if ($current_tab == 'current_job') {
    $sql_current = "SELECT 
        o.order_id, 
        o.status,
        r.name AS restaurant_name,
        ca.address_detail AS delivery_address,
        c.name AS customer_name,
        c.phone_number AS customer_phone, 
        o.special_instructions,
        o.total_amount
    FROM `Order` o
    JOIN Restaurant r ON o.restaurant_id = r.restaurant_id
    JOIN Customer c ON o.customer_id = c.customer_id
    LEFT JOIN CustomerAddress ca ON o.delivery_address_id = ca.address_id 
    WHERE o.rider_id = ? AND o.status IN ('PICKING_UP', 'ON_DELIVERY')";

    $stmt_current = $conn->prepare($sql_current);
    $stmt_current->bind_param("i", $rider_id);
    $stmt_current->execute();
    $result_current = $stmt_current->get_result();
    $current_job = $result_current->fetch_assoc(); // ดึงมาแค่ 1 งาน
    $stmt_current->close();
}

// 3. ประวัติการจัดส่ง (History)
if ($current_tab == 'history') {
    $sql_history = "SELECT 
        o.order_id, 
        o.order_time, 
        r.name AS restaurant_name,
        o.status,
        o.total_amount * 0.1 AS compensation 
    FROM `Order` o
    JOIN Restaurant r ON o.restaurant_id = r.restaurant_id
    WHERE o.rider_id = ? AND o.status IN ('DELIVERED', 'CANCELLED')
    ORDER BY o.order_time DESC";

    $stmt_history = $conn->prepare($sql_history);
    $stmt_history->bind_param("i", $rider_id);
    $stmt_history->execute();
    $history_jobs = $stmt_history->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_history->close();
}

$conn->close();

/**
 * ฟังก์ชันช่วยในการแสดงผลสถานะให้สวยงาม
 */
function get_status_badge_rider($status) {
    switch (strtoupper($status)) {
        case 'PENDING': return '<span style="background-color: #ffc107; color: #333; padding: 5px 10px; border-radius: 5px; font-weight: bold;">รอดำเนินการ</span>';
        case 'PREPARING': return '<span style="background-color: #007bff; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังเตรียม</span>';
        case 'READY_FOR_PICKUP': return '<span style="background-color: #ff9800; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">รอรับงาน</span>'; 
        case 'PICKING_UP': return '<span style="background-color: #ffc107; color: #333; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังไปรับสินค้า</span>';
        case 'ON_DELIVERY': return '<span style="background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">กำลังจัดส่ง</span>';
        case 'DELIVERED': return '<span style="background-color: #6f42c1; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">จัดส่งสำเร็จ</span>';
        case 'CANCELLED': return '<span style="background-color: #dc3545; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">ยกเลิก</span>';
        default: return '<span style="background-color: #6c757d; color: white; padding: 5px 10px; border-radius: 5px; font-weight: bold;">' . htmlspecialchars($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Rider Dashboard</title>
    <style>
        /* CSS จากโค้ดเดิมของคุณ */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #e3f2fd; margin: 0; padding: 0; }
        .header { background-color: #2196f3; color: white; padding: 15px 40px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5em; }
        .nav-links { display: flex; }
        .nav-links a { color: white; margin-left: 20px; text-decoration: none; font-weight: 600; transition: color 0.3s; padding: 8px 15px; border-radius: 5px; }
        .nav-links a:hover { color: #bbdefb; }
        .user-info { display: flex; align-items: center; }
        .user-info span { margin-right: 15px; }
        .logout-btn { background: #dc3545; color: white; border: none; padding: 8px 15px; border-radius: 5px; text-decoration: none; margin-left: 20px; transition: background 0.3s; }
        .logout-btn:hover { background: #c82333; }
        .container { max-width: 1200px; margin: 30px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 0 20px rgba(0, 0, 0, 0.05); }
        h2 { color: #1976d2; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-top: 0; }
        
        /* Tab Styles */
        .tabs { display: flex; border-bottom: 2px solid #eee; margin-bottom: 20px; }
        .tab-link { padding: 10px 20px; text-decoration: none; color: #555; font-weight: 600; border: 1px solid transparent; border-bottom: none; transition: background-color 0.3s; }
        .tab-link.active { border-color: #ccc; border-bottom: 2px solid white; background-color: #fff; color: #2196f3; }
        .nav-links a.active { background-color: rgba(255, 255, 255, 0.2); }
        
        /* Job Card Styling */
        .job-card { border: 1px solid #ccc; padding: 15px; margin-bottom: 15px; border-radius: 8px; background-color: #f4f8fb; }
        .job-card h4 { color: #2196f3; margin-top: 0; }
        .status-badge { background-color: #ffc107; padding: 5px 10px; border-radius: 5px; font-weight: bold; }
        .accept-btn { background-color: #4CAF50; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 10px; }
        .accept-btn:hover { background-color: #45a049; }
        .update-btn { background-color: #007bff; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; font-weight: bold; }

        /* Alerts */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
        .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        /* History Table */
        .history-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .history-table th, .history-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        .history-table th { background-color: #f1f8e9; color: #333; font-weight: 600; }
        .history-table tr:hover { background-color: #f9f9f9; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🏍️ Rider Portal</h1>
        <div class="nav-links">
            <a href="rider_dashboard.php?tab=available_jobs" class="<?php echo ($current_tab == 'available_jobs') ? 'active' : ''; ?>">งานที่ต้องรับ</a>
            <a href="rider_dashboard.php?tab=current_job" class="<?php echo ($current_tab == 'current_job') ? 'active' : ''; ?>">งานที่กำลังดำเนินการ</a>
            <a href="rider_dashboard.php?tab=history" class="<?php echo ($current_tab == 'history') ? 'active' : ''; ?>">ประวัติการจัดส่ง</a>
        </div>
        <div class="user-info">
            สวัสดี, <span><?php echo htmlspecialchars($user_name); ?></span> | 
            <a href="logout.php" class="logout-btn">ออกจากระบบ</a>
        </div>
    </div>
    
    <div class="container">
        <?php if (!empty($success_message) || isset($_GET['success'])): ?>
            <div class="alert success"><?php echo $success_message ?: "ดำเนินการสำเร็จ!"; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <?php if ($current_tab == 'available_jobs'): ?>
            <h2>งานจัดส่งที่พร้อมรับ</h2>
            
            <?php if (empty($available_jobs)): ?>
                <div class="job-card" style="background-color: #fff3e0; border-color: #ffcc80; text-align: center;">
                    <p style="color: #ff6f00; font-weight: bold; margin: 0;">🎉 ไม่มีงานจัดส่งที่พร้อมรับในขณะนี้</p>
                </div>
            <?php else: ?>
                <?php foreach ($available_jobs as $job): ?>
                    <div class="job-card">
                        <h4>Order #<?php echo htmlspecialchars($job['order_id']); ?> - รับจาก <?php echo htmlspecialchars($job['restaurant_name']); ?></h4>
                        <p>จัดส่งไปที่: <strong><?php echo htmlspecialchars($job['delivery_address'] ?? 'ไม่พบที่อยู่'); ?></strong></p>
                        <p>สถานะร้านค้า: <?php echo get_status_badge_rider($job['status']); ?></p>
                        <p style="font-size: 1.1em; font-weight: bold; color: #4CAF50;">ค่าตอบแทน: <?php echo number_format($job['compensation'], 2); ?> บาท</p>
                        
                        <form method="POST" action="rider_dashboard.php" style="display: inline-block;">
                            <input type="hidden" name="action" value="accept_job">
                            <input type="hidden" name="order_id" value="<?php echo $job['order_id']; ?>">
                            <button type="submit" class="accept-btn">✅ กดรับงานนี้</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>


        <?php if ($current_tab == 'current_job'): ?>
            <h2>งานที่กำลังดำเนินการ</h2>
            <?php if (!$current_job): ?>
                <div class="job-card" style="background-color: #f0f8ff; border-color: #bbdefb; text-align: center;">
                    <p style="color: #2196f3; font-weight: bold; margin: 0;">คุณยังไม่มีงานที่รับไว้ กรุณาไปที่ "งานที่ต้องรับ" เพื่อเลือกงาน</p>
                </div>
            <?php else: ?>
                <div class="job-card" style="background-color: #e8f5e9; border-color: #c8e6c9;">
                    <h4>📦 ออเดอร์ #<?php echo htmlspecialchars($current_job['order_id']); ?></h4>
                    <p>สถานะปัจจุบัน: <?php echo get_status_badge_rider($current_job['status']); ?></p>
                    <hr>
                    <p><strong>รับจาก:</strong> <?php echo htmlspecialchars($current_job['restaurant_name']); ?></p>
                    <p><strong>ส่งถึง:</strong> <?php echo htmlspecialchars($current_job['delivery_address'] ?? 'ไม่พบที่อยู่'); ?></p>
                    <p><strong>ลูกค้า:</strong> <?php echo htmlspecialchars($current_job['customer_name']); ?> (โทร: <?php echo htmlspecialchars($current_job['customer_phone']); ?>)</p>
                    <p><strong>หมายเหตุ:</strong> <?php echo htmlspecialchars($current_job['special_instructions'] ?? '-'); ?></p>
                    
                    <div style="margin-top: 15px;">
                        <form method="POST" action="rider_dashboard.php" style="display: flex; gap: 10px; align-items: center;">
                            <input type="hidden" name="action" value="update_delivery_status">
                            <input type="hidden" name="order_id" value="<?php echo $current_job['order_id']; ?>">
                            
                            <select name="new_status" style="padding: 8px; border-radius: 5px; border: 1px solid #ccc;">
                                <option value="PICKING_UP" <?php echo (strtoupper($current_job['status']) == 'PICKING_UP') ? 'selected' : ''; ?>>กำลังไปรับ</option>
                                <option value="ON_DELIVERY" <?php echo (strtoupper($current_job['status']) == 'ON_DELIVERY') ? 'selected' : ''; ?>>กำลังจัดส่ง</option>
                                <option value="DELIVERED">✅ ส่งสำเร็จ</option>
                            </select>
                            <button type="submit" class="update-btn">อัปเดตสถานะ</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>


        <?php if ($current_tab == 'history'): ?>
            <h2>ประวัติการจัดส่ง</h2>
            <?php if (empty($history_jobs)): ?>
                <p style="text-align: center; color: #555;">ยังไม่มีประวัติการจัดส่งที่เสร็จสมบูรณ์</p>
            <?php else: ?>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>เวลาสั่ง</th>
                            <th>ร้านค้า</th>
                            <th>สถานะ</th>
                            <th>ค่าตอบแทน</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history_jobs as $job): ?>
                            <tr>
                                <td>#<?php echo htmlspecialchars($job['order_id']); ?></td>
                                <td><?php echo htmlspecialchars($job['order_time']); ?></td>
                                <td><?php echo htmlspecialchars($job['restaurant_name']); ?></td>
                                <td><?php echo get_status_badge_rider($job['status']); ?></td>
                                <td><?php echo number_format($job['compensation'], 2); ?> บาท</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>

    </div>
</body>
</html>