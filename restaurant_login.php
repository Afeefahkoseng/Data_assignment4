<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// หากมีเซสชันของร้านอาหารอยู่แล้ว ให้พาไปยังแดชบอร์ดทันที
if (isset($_SESSION['restaurant_id'])) {
    header("Location: restaurant_dashboard.php");
    exit();
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // 1. Database Connection
    $conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
    if ($conn->connect_error) {
        die("Database Connection Failed: " . $conn->connect_error);
    }

    // 2. ตรวจสอบข้อมูลในตาราง Restaurant (เราจะใช้ username และ password ที่เก็บไว้ในตารางนี้)
    $stmt = $conn->prepare("SELECT restaurant_id, name, password_hash FROM Restaurant WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $restaurant = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    // 3. ตรวจสอบรหัสผ่าน
    // **ข้อควรระวัง:** ในระบบจริงควรใช้ password_verify กับรหัสผ่านที่เข้ารหัส (hashed)
    // แต่สำหรับ MVP นี้ เราจะใช้การเปรียบเทียบตรงไปตรงมาสำหรับ 'password_hash' หากคุณไม่ได้เข้ารหัสไว้
    if ($restaurant && $password === $restaurant['password_hash']) { 
        
        // 4. ตั้งค่า Session สำหรับร้านอาหาร
        $_SESSION['restaurant_id'] = $restaurant['restaurant_id'];
        $_SESSION['restaurant_name'] = $restaurant['name'];
        $_SESSION['user_role'] = 'Restaurant'; // กำหนดบทบาทเป็น 'Restaurant'

        // 5. Redirect ไปยังหน้าแดชบอร์ด
        header("Location: restaurant_dashboard.php");
        exit();
        
    } else {
        $message = '<div class="alert error">❌ ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>เข้าสู่ระบบร้านอาหาร</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .login-container { 
            background: white; 
            padding: 40px; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1); 
            width: 100%; 
            max-width: 400px;
            text-align: center;
        }
        h2 { 
            color: #00b14f; 
            margin-bottom: 25px; 
            font-size: 2em; 
            border-bottom: 2px solid #e0e0e0;
            padding-bottom: 10px;
        }
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
        }
        .form-group input[type="text"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            box-sizing: border-box;
            font-size: 1em;
            transition: border-color 0.3s;
        }
        .form-group input:focus {
            border-color: #00b14f;
            outline: none;
        }
        .login-btn {
            background-color: #ff9800;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 1.1em;
            font-weight: bold;
            width: 100%;
            transition: background-color 0.3s;
        }
        .login-btn:hover {
            background-color: #f57c00;
        }
        .alert {
            padding: 10px;
            border-radius: 6px;
            margin-bottom: 15px;
            font-weight: 600;
            text-align: center;
        }
        .alert.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>เข้าสู่ระบบร้านอาหาร 🍕</h2>
        <?php echo $message; ?>
        <form method="POST" action="restaurant_login.php">
            <div class="form-group">
                <label for="username">ชื่อผู้ใช้ (Username)</label>
                <input type="text" id="username" name="username" required>
            </div>
            <div class="form-group">
                <label for="password">รหัสผ่าน (Password)</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="login-btn">เข้าสู่ระบบ</button>
        </form>
    </div>
</body>
</html>