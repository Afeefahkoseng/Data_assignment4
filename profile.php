<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ตรวจสอบสิทธิ์การเข้าถึง
if ($_SESSION['user_role'] != 'Customer' || !isset($_SESSION['user_id'])) {
    header("Location: customer_login.php");
    exit();
}

$customer_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// ตรวจสอบการเชื่อมต่อฐานข้อมูล
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 1. จัดการการเพิ่มที่อยู่ใหม่
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add_address') {
    $address_detail = trim($_POST['address_detail']);
    $label = trim($_POST['label']);
    
    if (!empty($address_detail)) {
        $latitude = 0.00000000;
        $longitude = 0.00000000;
        
        $stmt = $conn->prepare("INSERT INTO CustomerAddress (customer_id, address_detail, label, latitude, longitude) VALUES (?, ?, ?, ?, ?)");
        
        if ($stmt === FALSE) {
            $error_message = "⚠️ Prepare Failed (Add Address): " . $conn->error;
        } else {
            // "issdd": i=int, s=string, s=string, d=double, d=double
            $stmt->bind_param("issdd", $customer_id, $address_detail, $label, $latitude, $longitude);
            if ($stmt->execute()) {
                // Redirect เพื่อให้ข้อมูลถูกโหลดใหม่ และป้องกันการส่งซ้ำ
                header("Location: profile.php?msg=add_success");
                exit();
            } else {
                $error_message = "⚠️ ข้อผิดพลาดในการเพิ่มที่อยู่: " . $stmt->error;
            }
            $stmt->close();
        }
    } else {
        $error_message = "กรุณากรอกรายละเอียดที่อยู่";
    }
}

// 2. จัดการการลบที่อยู่
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'delete_address') {
    $address_id = (int)$_POST['address_id'];
    $stmt = $conn->prepare("DELETE FROM CustomerAddress WHERE address_id = ? AND customer_id = ?");
    
    if ($stmt === FALSE) {
        $error_message = "⚠️ Prepare Delete Failed: " . $conn->error;
    } else {
        $stmt->bind_param("ii", $address_id, $customer_id);
        if ($stmt->execute()) {
            header("Location: profile.php?msg=delete_success");
            exit();
        } else {
            $error_message = "⚠️ ข้อผิดพลาดในการลบที่อยู่: " . $stmt->error;
        }
        $stmt->close();
    }
}

// ตรวจสอบ message ที่ส่งมาจากการ redirect
if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'add_success') {
        $success_message = "✅ เพิ่มที่อยู่ใหม่สำเร็จ!";
    } elseif ($_GET['msg'] == 'delete_success') {
        $success_message = "✅ ลบที่อยู่สำเร็จ!";
    }
}


// 3. ดึงข้อมูลลูกค้า
$stmt_cust = $conn->prepare("SELECT name, phone_number, email FROM Customer WHERE customer_id = ?");
$stmt_cust->bind_param("i", $customer_id);
$stmt_cust->execute();
$customer_data = $stmt_cust->get_result()->fetch_assoc();
$stmt_cust->close();

// 4. ดึงรายการที่อยู่ของลูกค้า
$stmt_addr = $conn->prepare("SELECT address_id, address_detail, label FROM CustomerAddress WHERE customer_id = ?");
$stmt_addr->bind_param("i", $customer_id);
$stmt_addr->execute();
$customer_addresses = $stmt_addr->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_addr->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="th">
<head><title>ข้อมูลส่วนตัวและการจัดการที่อยู่</title>
<style>
    body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; padding: 0; background-color: #f7f9fb; margin: 0; }
    .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
    .header h1 { margin: 0; font-size: 1.8em; }
    .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
    .header a:hover { opacity: 0.8; }
    .container { background: white; padding: 30px; border-radius: 12px; max-width: 900px; margin: 35px auto; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
    h2 { color: #333; border-bottom: 2px solid #ff9800; padding-bottom: 10px; margin-top: 20px; }
    
    .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
    .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

    /* Customer Info & Address List */
    .info-grid { display: grid; grid-template-columns: 150px 1fr; gap: 10px; margin-bottom: 30px; }
    .info-grid strong { color: #555; }

    .address-list { list-style: none; padding: 0; }
    .address-item { 
        padding: 15px; 
        border: 1px solid #00b14f; /* เปลี่ยนสีเส้นขอบให้ดูโดดเด่น */
        background-color: #e6ffed; /* สีพื้นหลังอ่อน ๆ */
        border-radius: 8px; 
        margin-bottom: 15px; 
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .address-item strong { color: #008f3f; margin-right: 10px; font-size: 1.1em; }
    .address-details { flex-grow: 1; }
    .delete-btn {
        background-color: #f44336;
        color: white;
        border: none;
        padding: 8px 12px;
        border-radius: 5px;
        cursor: pointer;
        transition: background-color 0.2s;
        font-size: 0.9em;
    }
    .delete-btn:hover { background-color: #d32f2f; }
    
    /* Add Address Form */
    .add-form input[type="text"], .add-form textarea {
        width: 100%;
        padding: 10px;
        margin-bottom: 15px;
        border: 1px solid #ccc;
        border-radius: 5px;
        box-sizing: border-box;
    }
    .add-form label {
        font-weight: bold;
        display: block;
        margin-top: 15px;
    }
    .add-form button {
        background-color: #ff9800;
        color: white;
        padding: 10px 20px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-size: 1em;
        transition: background-color 0.2s;
        font-weight: bold;
    }
    .add-form button:hover { background-color: #f57c00; }

</style>
</head>
<body>
    <div class="header">
        <h1>👤 ข้อมูลส่วนตัว</h1>
        <a href="customer_dashboard.php">🏠 กลับหน้าหลัก</a>
    </div>
    <div class="container">
        <?php if (!empty($success_message)): ?>
            <div class="alert success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert error"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <h2>ข้อมูลบัญชี</h2>
        <div class="info-grid">
            <strong>ชื่อ:</strong> <span><?php echo htmlspecialchars($customer_data['name'] ?? 'N/A'); ?></span>
            <strong>อีเมล:</strong> <span><?php echo htmlspecialchars($customer_data['email'] ?? 'N/A'); ?></span>
            <strong>เบอร์โทร:</strong> <span><?php echo htmlspecialchars($customer_data['phone_number'] ?? 'N/A'); ?></span>
        </div>

        <hr/>
        
        <h2>📍 ที่อยู่สำหรับจัดส่ง</h2>
        
        <?php if (!empty($customer_addresses)): ?>
            <ul class="address-list">
                <?php foreach ($customer_addresses as $addr): ?>
                    <li class="address-item">
                        <div class="address-details">
                            <strong><?php echo htmlspecialchars($addr['label'] ?? 'ไม่ระบุ'); ?>:</strong> 
                            <?php echo htmlspecialchars($addr['address_detail']); ?>
                        </div>
                        <form method="POST" action="profile.php">
                            <input type="hidden" name="action" value="delete_address">
                            <input type="hidden" name="address_id" value="<?php echo $addr['address_id']; ?>">
                            <button type="submit" class="delete-btn" onclick="return confirm('คุณต้องการลบที่อยู่นี้หรือไม่?');">ลบ</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p style="color: #f5c00; font-weight: bold;">⚠️ ยังไม่มีที่อยู่บันทึกไว้ กรุณาเพิ่มที่อยู่ด้านล่าง</p>
        <?php endif; ?>

        <h3>+ เพิ่มที่อยู่ใหม่</h3>
        <form method="POST" action="profile.php" class="add-form">
            <input type="hidden" name="action" value="add_address">
            
            <label for="address_detail">รายละเอียดที่อยู่เต็ม (เลขที่, ถนน, หมู่, แขวง/ตำบล):</label>
            <textarea name="address_detail" rows="3" required placeholder="เช่น 45/1 Home Office, Thonglor"></textarea>
            
            <label for="label">ชื่อเรียกที่อยู่ (เช่น บ้าน, ที่ทำงาน, บ้านเพื่อน):</label>
            <input type="text" name="label" required placeholder="เช่น บ้าน">
            
            <button type="submit">บันทึกที่อยู่</button>
        </form>

    </div>
</body>
</html>