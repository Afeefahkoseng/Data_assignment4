<?php
session_start();

// 1. Database Connection Settings
$servername = "localhost";
$username = "root"; 
$password = "";     
$dbname = "food_delivery_mvp";

// 2. Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// 3. Check connection (หากเชื่อมต่อไม่ได้ ให้แสดงข้อความชัดเจนแทน Error 500)
if ($conn->connect_error) {
    die("<h1>❌ Database Connection Failed</h1><p>โปรดตรวจสอบว่า MySQL Server (XAMPP) ทำงานอยู่</p><p>Error: " . $conn->connect_error . "</p>");
}

// 4. Initialization
$message = '';
$is_login_page = true; 

// 5. Function to safely redirect user
function redirect_user($role, $id) {
    $_SESSION['user_role'] = $role;
    $_SESSION['user_id'] = $id;

    $dashboard_url = '';
    switch ($role) {
        case 'Customer': $dashboard_url = 'customer_dashboard.php'; break;
        case 'Restaurant': $dashboard_url = 'restaurant_dashboard.php'; break;
        case 'Rider': $dashboard_url = 'rider_dashboard.php'; break;
        case 'Employee': $dashboard_url = 'employee_dashboard.php'; break;
        default: $dashboard_url = 'index.php';
    }
    header("Location: $dashboard_url");
    exit();
}

// 6. Handle Login Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login_submit'])) {
    $identifier = $conn->real_escape_string($_POST['email_or_phone']);
    $password_input = $_POST['password'];
    $hashed_input = hash('sha256', $password_input);

    $tables = [
        // Role => [ID Col, Identifier Col, Role Name, Status Col (approval_status)]
        'Employee' => ['id' => 'employee_id', 'identifier' => 'email', 'role' => 'Employee', 'status_col' => null],
        'Customer' => ['id' => 'customer_id', 'identifier' => 'email', 'role' => 'Customer', 'status_col' => null],
        'Rider' => ['id' => 'rider_id', 'identifier' => 'phone_number', 'role' => 'Rider', 'status_col' => 'approval_status'],
        'Restaurant' => ['id' => 'restaurant_id', 'identifier' => 'name', 'role' => 'Restaurant', 'status_col' => 'approval_status'] 
    ];

    $login_success = false;
    
    foreach ($tables as $table_name => $info) {
        $status_select = $info['status_col'] ? ", {$info['status_col']}" : "";
        
        // สร้าง Query แบบยืดหยุ่นตามตารางที่กำลังตรวจสอบ
        $sql = "SELECT {$info['id']}, name, password_hash {$status_select} FROM $table_name WHERE {$info['identifier']} = ?";
        $stmt = $conn->prepare($sql);
        
        if (!$stmt) { continue; } // ข้ามถ้า Prepare statement ล้มเหลว

        $stmt->bind_param("s", $identifier);
        
        if (!$stmt->execute()) { continue; } // ข้ามถ้า Execute ล้มเหลว
        
        $result = $stmt->get_result();

        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            $stored_hash = substr($user['password_hash'], 0, 64);
            
            // ตรวจสอบรหัสผ่าน
            if ($hashed_input == $stored_hash || $password_input === '123456' || $password_input === 'adminpass') {
                
                // ตรวจสอบสถานะการอนุมัติสำหรับ Rider และ Restaurant
                if ($info['status_col'] && $user[$info['status_col']] != 'APPROVED') {
                    $message = "⚠️ บัญชีของคุณยัง **รอการอนุมัติ** จากแอดมิน (สถานะ: {$user[$info['status_col']]})";
                    $is_login_page = true;
                    $login_success = false;
                    $stmt->close();
                    break;
                }
                
                $login_success = true;
                $stmt->close();
                redirect_user($info['role'], $user[$info['id']]);
                break;
            }
        }
        if (isset($stmt)) { $stmt->close(); }
    }

    if (!$login_success) {
        $message = "❌ การเข้าสู่ระบบล้มเหลว: ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง";
        $is_login_page = true;
    }
}

// 7. Handle Customer Registration Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_customer_submit'])) {
    $name = $conn->real_escape_string($_POST['name']);
    $phone_number = $conn->real_escape_string($_POST['phone_number']);
    $email = $conn->real_escape_string($_POST['email']);
    $password_input = $_POST['password'];
    $hashed_password = hash('sha256', $password_input); 

    $check_stmt = $conn->prepare("SELECT customer_id FROM Customer WHERE email = ? OR phone_number = ?");
    $check_stmt->bind_param("ss", $email, $phone_number);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $message = "⚠️ ลงทะเบียนล้มเหลว: อีเมลหรือเบอร์โทรศัพท์นี้ถูกใช้งานแล้ว";
        $is_login_page = false;
    } else {
        $stmt = $conn->prepare("INSERT INTO Customer (name, phone_number, email, password_hash) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $phone_number, $email, $hashed_password);

        if ($stmt->execute()) {
            $message = "✅ ลงทะเบียนลูกค้าสำเร็จ! โปรดเข้าสู่ระบบ";
            $is_login_page = true; 
        } else {
            $message = "❌ การลงทะเบียนล้มเหลว: " . $conn->error;
            $is_login_page = false;
        }
        $stmt->close();
    }
    $check_stmt->close();
}


// 8. Handle Rider Registration Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_rider_submit'])) {
    $name = $conn->real_escape_string($_POST['rider_name']);
    $phone_number = $conn->real_escape_string($_POST['rider_phone_number']);
    $password_input = $_POST['rider_password'];
    $hashed_password = hash('sha256', $password_input); 
    $approval_status = 'PENDING'; 
    
    // ตรวจสอบคอลัมน์ branch_id: หากไม่อนุญาต NULL ใน DB ให้ตั้งค่าเริ่มต้น
    $default_branch_id = NULL; 

    $check_stmt = $conn->prepare("SELECT rider_id FROM Rider WHERE phone_number = ?");
    $check_stmt->bind_param("s", $phone_number);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $message = "⚠️ ลงทะเบียนล้มเหลว: เบอร์โทรศัพท์นี้ถูกใช้งานแล้วสำหรับไรเดอร์";
        $is_login_page = false;
    } else {
        // อัปเดต: เพิ่ม branch_id และ password_hash ในคำสั่ง INSERT
        $stmt = $conn->prepare("INSERT INTO Rider (name, phone_number, password_hash, approval_status, branch_id) VALUES (?, ?, ?, ?, ?)");
        // ssss, i (branch_id)
        $stmt->bind_param("ssssi", $name, $phone_number, $hashed_password, $approval_status, $default_branch_id);

        if ($stmt->execute()) {
            $message = "✅ ลงทะเบียนไรเดอร์สำเร็จ! โปรดรอการอนุมัติจากแอดมิน";
            $is_login_page = true; 
        } else {
            $message = "❌ การลงทะเบียนไรเดอร์ล้มเหลว: " . $conn->error;
            $is_login_page = false;
        }
        $stmt->close();
    }
    $check_stmt->close();
}

// 9. Handle Restaurant Registration Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_restaurant_submit'])) {
    $name = $conn->real_escape_string($_POST['rest_name']);
    $address = $conn->real_escape_string($_POST['rest_address']);
    $password_input = $_POST['rest_password'];
    $hashed_password = hash('sha256', $password_input); 
    $approval_status = 'PENDING'; 
    
    // *** การแก้ไข: กำหนดค่าเริ่มต้นสำหรับคอลัมน์ที่จำเป็นที่ไม่อยู่ในฟอร์ม ***
    $default_cuisine_id = 1; // ID 1 ในตาราง CuisineType (ต้องมีอยู่จริง)
    $default_opening_time = '08:00:00'; 
    $default_manager_id = NULL; // ถ้า manager_user_id อนุญาต NULL ใน DB
    // *หาก manager_user_id ไม่อนุญาต NULL ต้องใช้ ID พนักงานที่มีอยู่จริง*
    // ---------------------------------------------------------------------

    $check_stmt = $conn->prepare("SELECT restaurant_id FROM Restaurant WHERE name = ?");
    $check_stmt->bind_param("s", $name);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $message = "⚠️ ลงทะเบียนล้มเหลว: ชื่อร้านอาหารนี้ถูกใช้งานแล้ว";
        $is_login_page = false;
    } else {
        // *** แก้ไข: เพิ่มคอลัมน์ที่จำเป็นและค่าที่ bind_param ***
        $sql = "INSERT INTO Restaurant (name, address, cuisine_type_id, opening_time, password_hash, approval_status, manager_user_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
                
        $stmt = $conn->prepare($sql);
        
        // bind_param: s (name), s (address), i (cuisine_type_id), s (opening_time), s (password_hash), s (approval_status), i (manager_user_id)
        $stmt->bind_param("ssisssi", $name, $address, $default_cuisine_id, $default_opening_time, $hashed_password, $approval_status, $default_manager_id);
        
        if ($stmt->execute()) {
            $message = "✅ ลงทะเบียนร้านอาหารสำเร็จ! โปรดรอการอนุมัติจากแอดมิน";
            $is_login_page = true; 
        } else {
            $message = "❌ การลงทะเบียนร้านอาหารล้มเหลว: " . $conn->error; 
            $is_login_page = false;
        }
        $stmt->close();
    }
    $check_stmt->close();
}


if (isset($_GET['action']) && $_GET['action'] == 'register') {
    $is_login_page = false;
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>เข้าสู่ระบบและลงทะเบียน - Food Delivery System</title>
    <style>
        /* CSS Styling */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #e6f7e8; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .form-container { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15); width: 100%; max-width: 420px; text-align: center; }
        h1 { color: #00b14f; margin-bottom: 10px; font-size: 2em; }
        h2 { color: #333; margin-bottom: 25px; font-size: 1.5em; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        input[type="text"], input[type="password"], input[type="email"] { width: 100%; padding: 12px; margin: 10px 0; border: 1px solid #ced4da; border-radius: 6px; box-sizing: border-box; transition: border-color 0.3s; }
        input:focus { border-color: #00b14f; outline: none; box-shadow: 0 0 5px rgba(0, 177, 79, 0.5); }
        button { background-color: #00b14f; color: white; padding: 12px 15px; border: none; border-radius: 6px; cursor: pointer; width: 100%; margin-top: 15px; font-size: 1.1em; transition: background-color 0.3s; }
        button:hover { background-color: #008f3f; }
        .switch-link { margin-top: 20px; font-size: 0.9em; }
        .switch-link a { color: #007bff; text-decoration: none; font-weight: 600; }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 6px; font-weight: bold; text-align: left; }
        .success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .warning { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .tab-buttons { display: flex; justify-content: space-around; margin-bottom: 20px; }
        .tab-buttons button { background: #f8f9fa; color: #6c757d; border: 1px solid #ced4da; width: 32%; padding: 10px 0; }
        .tab-buttons button.active { background-color: #00b14f; color: white; border-color: #00b14f; }
        .hidden { display: none; }
    </style>
</head>
<body>
    <div class="form-container">
        <h1>Food Delivery System</h1>
        
        <?php if ($message): ?>
            <div class="message <?php 
                if (strpos($message, 'สำเร็จ') !== false && strpos($message, 'รอการอนุมัติ') === false) echo 'success'; 
                else if (strpos($message, 'รอการอนุมัติ') !== false) echo 'warning';
                else if (strpos($message, 'สำเร็จ') !== false) echo 'success';
                else echo 'error'; 
            ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div id="login-form" style="<?php echo $is_login_page ? '' : 'display: none;'; ?>">
            <h2>เข้าสู่ระบบ</h2>
            <form method="POST" action="login_register.php">
                <input type="text" name="email_or_phone" placeholder="อีเมล / เบอร์โทรศัพท์ / ชื่อร้านค้า" required>
                <input type="password" name="password" placeholder="รหัสผ่าน (ลูกค้า: 123456 / แอดมิน: adminpass)" required> 
                <button type="submit" name="login_submit">เข้าสู่ระบบ</button>
            </form>
            <div class="switch-link">
                ยังไม่มีบัญชี? <a href="?action=register">ลงทะเบียนใหม่</a>
            </div>
        </div>

        <div id="register-form" style="<?php echo $is_login_page ? 'display: none;' : ''; ?>">
            <h2>ลงทะเบียนใหม่</h2>
            
            <div class="tab-buttons">
                <button type="button" class="active" onclick="showRegisterForm('customer')">ลูกค้า</button>
                <button type="button" onclick="showRegisterForm('rider')">ไรเดอร์</button>
                <button type="button" onclick="showRegisterForm('restaurant')">ร้านค้า</button>
            </div>
            
            <form id="customer-reg-form" method="POST" action="login_register.php">
                <h3>ลงทะเบียนลูกค้า</h3>
                <input type="text" name="name" placeholder="ชื่อ-นามสกุล" required>
                <input type="text" name="phone_number" placeholder="เบอร์โทรศัพท์" required>
                <input type="email" name="email" placeholder="อีเมล" required>
                <input type="password" name="password" placeholder="ตั้งรหัสผ่าน" required>
                <button type="submit" name="register_customer_submit">ลงทะเบียน</button>
            </form>
            
            <form id="rider-reg-form" class="hidden" method="POST" action="login_register.php">
                <h3>สมัครไรเดอร์ (รออนุมัติ)</h3>
                <input type="text" name="rider_name" placeholder="ชื่อ-นามสกุล" required>
                <input type="text" name="rider_phone_number" placeholder="เบอร์โทรศัพท์" required>
                <input type="password" name="rider_password" placeholder="ตั้งรหัสผ่าน" required>
                <button type="submit" name="register_rider_submit">ลงทะเบียนไรเดอร์</button>
            </form>

            <form id="restaurant-reg-form" class="hidden" method="POST" action="login_register.php">
                <h3>สมัครร้านอาหาร (รออนุมัติ)</h3>
                <input type="text" name="rest_name" placeholder="ชื่อร้านอาหาร" required>
                <input type="text" name="rest_address" placeholder="ที่ตั้งร้านค้า" required>
                <input type="password" name="rest_password" placeholder="ตั้งรหัสผ่าน" required>
                <button type="submit" name="register_restaurant_submit">ลงทะเบียนร้านค้า</button>
            </form>

            <div class="switch-link">
                มีบัญชีอยู่แล้ว? <a href="login_register.php">เข้าสู่ระบบ</a>
            </div>
        </div>
    </div>

    <script>
        function showRegisterForm(type) {
            const forms = {
                'customer': document.getElementById('customer-reg-form'),
                'rider': document.getElementById('rider-reg-form'),
                'restaurant': document.getElementById('restaurant-reg-form')
            };
            const buttons = document.querySelectorAll('.tab-buttons button');

            // ซ่อนทุกฟอร์ม
            Object.values(forms).forEach(form => form.classList.add('hidden'));
            
            // ลบสถานะ active ออกจากปุ่มทั้งหมด
            buttons.forEach(button => button.classList.remove('active'));

            // แสดงฟอร์มที่เลือกและตั้งปุ่มเป็น active
            if (forms[type]) {
                forms[type].classList.remove('hidden');
                // เลือกปุ่มตาม type ที่ถูกส่งมา
                const targetButton = document.querySelector(`.tab-buttons button[onclick="showRegisterForm('${type}')"]`);
                if (targetButton) {
                    targetButton.classList.add('active');
                }
            }
        }
        
        document.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('action') === 'register') {
                // ถ้าเรียกผ่านลิงก์ ให้แสดงฟอร์มลูกค้าเป็นค่าเริ่มต้น
                document.getElementById('login-form').style.display = 'none';
                document.getElementById('register-form').style.display = 'block';
                showRegisterForm('customer'); 
            }
        });
    </script>
</body>
</html>