<?php
// ... (PHP code remains the same as previously provided, handling session, DB connection, data updates, and data fetching)
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check
if ($_SESSION['user_role'] != 'Customer' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}

$customer_id = $_SESSION['user_id'];
$customer_data = [];
$message = '';

// 1. Database Connection (กรุณาตรวจสอบชื่อฐานข้อมูลว่าถูกต้องตามที่คุณตั้งหรือไม่)
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { die("Database Connection Failed: " . $conn->connect_error); }


// 2. จัดการการอัปเดตข้อมูล (PHP POST Logic)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name']);
    $phone_number = trim($_POST['phone_number']);
    $email = trim($_POST['email']);
    $new_password = $_POST['new_password'];
    
    if (empty($name) || empty($phone_number) || empty($email)) {
        $message = "❌ กรุณากรอกข้อมูลให้ครบทุกช่อง (ยกเว้นรหัสผ่านใหม่)";
    } else {
        $sql_update = "UPDATE Customer SET name = ?, phone_number = ?, email = ? ";
        $params = [$name, $phone_number, $email];
        $types = "sss"; 

        if (!empty($new_password)) {
            $password_hash = hash('sha256', $new_password); 
            $sql_update .= ", password_hash = ? ";
            $params[] = $password_hash;
            $types .= "s";
        }

        $sql_update .= " WHERE customer_id = ?";
        $params[] = $customer_id;
        $types .= "i";

        $stmt = $conn->prepare($sql_update);
        if (!$stmt) { die("Prepare Update Query Failed: " . $conn->error); }
        
        $bind_args = [];
        $bind_args[] = $types;
        for ($i = 0; $i < count($params); $i++) {
            $bind_args[] = &$params[$i]; 
        }
        
        call_user_func_array([$stmt, 'bind_param'], $bind_args);
        
        if ($stmt->execute()) {
            $message = "✅ อัปเดตข้อมูลส่วนตัวสำเร็จแล้ว";
            $_SESSION['user_name'] = $name; 
        } else {
            if ($conn->errno == 1062) {
                $message = "❌ อีเมลหรือเบอร์โทรศัพท์นี้ถูกใช้โดยผู้ใช้งานอื่นแล้ว";
            } else {
                $message = "❌ เกิดข้อผิดพลาดในการอัปเดตข้อมูล: " . $stmt->error;
            }
        }
        $stmt->close();
    }
}


// 3. ดึงข้อมูลลูกค้าปัจจุบัน (เพื่อแสดงในฟอร์ม)
$stmt_data = $conn->prepare("SELECT name, phone_number, email FROM Customer WHERE customer_id = ?");
$stmt_data->bind_param("i", $customer_id);
$stmt_data->execute();
$result_data = $stmt_data->get_result();
if ($row = $result_data->fetch_assoc()) {
    $customer_data = $row;
}
$stmt_data->close();
$conn->close();

if (empty($customer_data)) {
    $message = "❌ ไม่สามารถดึงข้อมูลลูกค้าปัจจุบันได้";
}

$cart_item_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_item_count += $item['quantity'];
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>แก้ไขโปรไฟล์ลูกค้า</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 650px; margin: 35px auto; padding: 35px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #e0e0e0; padding-bottom: 10px; margin-top: 0; }
        
        .form-group { margin-bottom: 20px; text-align: left; }
        .form-group label { 
            display: block; 
            margin-bottom: 5px; 
            font-weight: 600; 
            color: #444; 
            font-size: 0.95em;
        }
        .form-group input { 
            width: 100%; 
            padding: 12px; 
            border: 1px solid #ced4da; 
            border-radius: 8px; 
            box-sizing: border-box; 
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .form-group input:focus {
            border-color: #00b14f;
            box-shadow: 0 0 0 3px rgba(0, 177, 79, 0.2);
            outline: none;
        }
        
        .update-btn { 
            background-color: #ff9800; 
            color: white; 
            border: none; 
            padding: 15px 20px; 
            border-radius: 8px; 
            cursor: pointer; 
            font-weight: bold; 
            width: 100%; 
            margin-top: 20px; 
            font-size: 1.1em;
            transition: background-color 0.2s;
        }
        .update-btn:hover { background-color: #f57c00; }
        
        .message-box { padding: 15px; margin-bottom: 25px; border-radius: 8px; font-weight: bold; }
        .success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        hr { border: 0; height: 1px; background: #eee; margin: 30px 0; }
        .password-section h3 { color: #555; margin-top: 0; font-size: 1.2em;}
    </style>
</head>
<body>
    <div class="header">
        <h1>👤 แก้ไขข้อมูลส่วนตัว</h1>
        <div>
            <a href="customer_dashboard.php">🏠 หน้าหลัก</a>
            <a href="customer_orders.php">🛒 ออเดอร์ของฉัน</a>
            <a href="cart.php">ตะกร้า (<?php echo $cart_item_count; ?>)</a>
            <a href="logout.php">ออกจากระบบ</a>
        </div>
    </div>
    <div class="container">
        <h2>อัปเดตโปรไฟล์ของคุณ</h2>
        
        <?php if (!empty($message)): ?>
            <div class="message-box <?php echo (strpos($message, '❌') !== false || strpos($message, 'อีเมล') !== false) ? 'error' : 'success'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($customer_data)): ?>
        <form method="POST" action="customer_profile.php">
            <input type="hidden" name="update_profile" value="1">

            <div class="form-group">
                <label for="name">ชื่อ-นามสกุล:</label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($customer_data['name']); ?>" required>
            </div>

            <div class="form-group">
                <label for="phone_number">เบอร์โทรศัพท์:</label>
                <input type="text" id="phone_number" name="phone_number" value="<?php echo htmlspecialchars($customer_data['phone_number']); ?>" required>
            </div>

            <div class="form-group">
                <label for="email">อีเมล:</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($customer_data['email']); ?>" required>
            </div>

            <hr>

            <div class="password-section">
                <h3>เปลี่ยนรหัสผ่าน</h3>
                <div class="form-group">
                    <label for="new_password">รหัสผ่านใหม่:</label>
                    <input type="password" id="new_password" name="new_password" placeholder="เว้นว่างไว้หากไม่ต้องการเปลี่ยนรหัสผ่าน">
                </div>
            </div>

            <button type="submit" class="update-btn">บันทึกการเปลี่ยนแปลง</button>
        </form>
        <?php endif; ?>
    </div>
</body>
</html>