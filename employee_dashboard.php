<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. Security Check & Initialization
if ($_SESSION['user_role'] != 'Employee' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}
$user_id = $_SESSION['user_id'];
$error_message = '';
$success_message = '';

// 2. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { die("Database Connection Failed: " . $conn->connect_error); }

// 3. ดึงชื่อ Employee
$user_name = "พนักงาน"; 
$stmt = $conn->prepare("SELECT name FROM Employee WHERE employee_id = ?");
$stmt->bind_param("i", $user_id); 
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $user_name = $row['name'];
    $_SESSION['user_name'] = $user_name; // บันทึกชื่อไว้ใช้ในหน้าอื่น
}
$stmt->close();

// --- PHP LOGIC: การจัดการอนุมัติ (Approval/Rejection) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $item_id = (int)$_POST['item_id'];
    $item_type = $_POST['item_type']; 
    $new_status = ($_POST['action'] == 'approve') ? 'APPROVED' : 'REJECTED';
    $table_name = ($item_type == 'restaurant') ? 'Restaurant' : 'Rider';
    $id_column = ($item_type == 'restaurant') ? 'restaurant_id' : 'rider_id';
    $display_type = ($item_type == 'restaurant') ? 'ร้านอาหาร' : 'ไรเดอร์';

    if ($item_id > 0) {
        $sql_update = "UPDATE {$table_name} SET approval_status = ? WHERE {$id_column} = ? AND approval_status = 'PENDING'";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("si", $new_status, $item_id);
        
        if ($stmt_update->execute()) {
            if ($conn->affected_rows > 0) {
                $success_message = "✅ {$display_type} ID: {$item_id} ได้รับการ " . 
                                   (($new_status == 'APPROVED') ? 'อนุมัติ' : 'ปฏิเสธ') . " เรียบร้อยแล้ว";
            } else {
                $error_message = "⚠️ ไม่สามารถดำเนินการได้: รายการนี้อาจถูกจัดการไปแล้ว";
            }
        } else {
            $error_message = "⚠️ ข้อผิดพลาดในการอัปเดตฐานข้อมูล: " . $conn->error;
        }
        $stmt_update->close();
    }
}


// --- PHP LOGIC: ดึงรายการรออนุมัติ (Pending Lists) ---
$pending_restaurants = [];
$pending_riders = [];

// ดึงร้านอาหารที่รออนุมัติ (ใช้ address แทน phone_number)
$sql_rest = "SELECT restaurant_id, name, address FROM Restaurant WHERE approval_status = 'PENDING'"; 
$result_rest = $conn->query($sql_rest);
$pending_restaurants = $result_rest->fetch_all(MYSQLI_ASSOC); 

// ดึงไรเดอร์ที่รออนุมัติ
$sql_rider = "SELECT rider_id, name, phone_number FROM Rider WHERE approval_status = 'PENDING'";
$result_rider = $conn->query($sql_rider);
$pending_riders = $result_rider->fetch_all(MYSQLI_ASSOC);


$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Employee Dashboard (Admin)</title>
    <style>
        /* CSS */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #fce4ec; margin: 0; padding: 0; }
        .header { background-color: #e91e63; color: white; padding: 15px 40px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5em; }
        .nav-links a { color: white; margin-left: 20px; text-decoration: none; font-weight: 600; transition: color 0.3s; }
        .nav-links a:hover { color: #f8bbd0; }
        .user-info { display: flex; align-items: center; }
        .logout-btn { background: #333; color: white; border: none; padding: 8px 15px; border-radius: 5px; text-decoration: none; margin-left: 20px; transition: background 0.3s; }
        .logout-btn:hover { background: #555; }
        .container { max-width: 1200px; margin: 30px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 0 20px rgba(0, 0, 0, 0.05); }
        h2 { color: #ad1457; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-top: 0; }
        .approval-list { margin-top: 20px; }
        .pending-item { 
            border: 1px solid #f06292; 
            padding: 15px; 
            margin-bottom: 10px; 
            border-radius: 8px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            background-color: #fffafa; 
        }
        .pending-item p { margin: 0; font-weight: 500; }
        .pending-item div { display: flex; gap: 10px; }
        .btn-approve { background: #4CAF50; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; transition: background 0.3s; }
        .btn-approve:hover { background: #45a049; }
        .btn-reject { background: #f44336; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; transition: background 0.3s; }
        .btn-reject:hover { background: #d32f2f; }
        
        /* Alerts */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
        .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="header">
        <h1>⚙️ Admin Portal (<?php echo $user_name; ?>)</h1>
        <div class="nav-links">
            <a href="#approval">อนุมัติการสมัคร</a>
            <a href="employee_reports.php">รายงานระบบ</a>
            <a href="employee_user_management.php">จัดการผู้ใช้</a>
        </div>
        <div class="user-info">
            สวัสดี, <span><?php echo htmlspecialchars($user_name); ?></span> | 
            <a href="logout.php" class="logout-btn">ออกจากระบบ</a>
        </div>
    </div>
    <div class="container">
        <?php if (!empty($success_message)): ?>
            <div class="alert success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <h2 id="approval">🛠️ รายการรอการอนุมัติ (Pending Approvals)</h2>
        
        <div class="approval-list">
            
            <h3>ร้านอาหารที่รออนุมัติ (<?php echo count($pending_restaurants); ?> รายการ)</h3>
            <?php if (empty($pending_restaurants)): ?>
                <p style="color: #666;">🎉 ไม่มีร้านอาหารที่รอการอนุมัติ</p>
            <?php else: ?>
                <?php foreach ($pending_restaurants as $rest): ?>
                    <div class="pending-item">
                        <p>
                            **ร้านอาหาร:** <?php echo htmlspecialchars($rest['name']); ?> 
                            (ID: <?php echo htmlspecialchars($rest['restaurant_id']); ?>) 
                            | ที่อยู่: **<?php echo htmlspecialchars($rest['address'] ?? '-'); ?>**
                        </p>
                        <div class="approval-actions">
                            <form method="POST" action="employee_dashboard.php" style="display: inline;">
                                <input type="hidden" name="item_id" value="<?php echo $rest['restaurant_id']; ?>">
                                <input type="hidden" name="item_type" value="restaurant">
                                <button type="submit" name="action" value="approve" class="btn-approve">✅ อนุมัติ</button>
                            </form>
                            <form method="POST" action="employee_dashboard.php" style="display: inline;">
                                <input type="hidden" name="item_id" value="<?php echo $rest['restaurant_id']; ?>">
                                <input type="hidden" name="item_type" value="restaurant">
                                <button type="submit" name="action" value="reject" class="btn-reject">❌ ปฏิเสธ</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <hr style="margin: 30px 0;">

            <h3>ไรเดอร์ที่รออนุมัติ (<?php echo count($pending_riders); ?> รายการ)</h3>
            <?php if (empty($pending_riders)): ?>
                <p style="color: #666;">🎉 ไม่มีไรเดอร์ที่รอการอนุมัติ</p>
            <?php else: ?>
                <?php foreach ($pending_riders as $rider): ?>
                    <div class="pending-item">
                        <p>
                            **ไรเดอร์:** <?php echo htmlspecialchars($rider['name']); ?> 
                            (ID: <?php echo htmlspecialchars($rider['rider_id']); ?>) 
                            | เบอร์โทร: **<?php echo htmlspecialchars($rider['phone_number']); ?>**
                        </p>
                        <div class="approval-actions">
                             <form method="POST" action="employee_dashboard.php" style="display: inline;">
                                <input type="hidden" name="item_id" value="<?php echo $rider['rider_id']; ?>">
                                <input type="hidden" name="item_type" value="rider">
                                <button type="submit" name="action" value="approve" class="btn-approve">✅ อนุมัติ</button>
                            </form>
                            <form method="POST" action="employee_dashboard.php" style="display: inline;">
                                <input type="hidden" name="item_id" value="<?php echo $rider['rider_id']; ?>">
                                <input type="hidden" name="item_type" value="rider">
                                <button type="submit" name="action" value="reject" class="btn-reject">❌ ปฏิเสธ</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
        
        <h2 id="reports">📈 รายงานระบบ</h2>
        <p>คลิกที่เมนูด้านบนเพื่อเข้าสู่หน้า **รายงานระบบ** และ **จัดการผู้ใช้** (หากไฟล์ `employee_reports.php` และ `employee_user_management.php` ถูกสร้างแล้ว)</p>
    </div>
</body>
</html>