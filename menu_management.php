<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ... (ส่วน PHP เดิมทั้งหมด: การตรวจสอบสิทธิ์, การเชื่อมต่อ DB, ดึง restaurant_id, จัดการ POST actions, จัดการ GET edit, ดึง menu_items) ... 
// ผมตัดส่วน PHP เดิมออกเพื่อความกระชับ แต่ให้ใช้ PHP Code เดิมทั้งหมดที่ให้ไปในคำตอบก่อนหน้า

$restaurant_user_id = $_SESSION['user_id'];
$restaurant_id = null;
$menu_items = [];
$error_message = '';
$success_message = '';
$edit_item = null; 
$debug_message = '';

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { die("Database Connection Failed: " . $conn->connect_error); }

// 2. ดึง ID ร้านอาหารที่เชื่อมโยงกับผู้ใช้งานนี้
$stmt_res = $conn->prepare("SELECT restaurant_id FROM Restaurant WHERE manager_user_id = ?"); 
if (!$stmt_res) { die("Prepare Restaurant ID Query Failed: " . $conn->error); }
$stmt_res->bind_param("i", $restaurant_user_id);
$stmt_res->execute();
$result_res = $stmt_res->get_result();
if ($row = $result_res->fetch_assoc()) {
    $restaurant_id = $row['restaurant_id'];
}
$stmt_res->close();

if (!$restaurant_id) {
    $debug_message = "❌ **ข้อผิดพลาดร้ายแรง:** ไม่พบ Restaurant ID ที่เชื่อมโยงกับ User ID: **{$restaurant_user_id}** (โปรดตรวจสอบตาราง `Restaurant`)";
} else {
    $debug_message = "✅ **Restaurant ID ที่ใช้งาน:** **{$restaurant_id}**";
}

// 3. จัดการ POST Actions (Add, Edit, Delete) 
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
        }
    }

    elseif ($action == 'delete' && isset($_POST['menu_item_id'])) {
        $menu_item_id = (int)$_POST['menu_item_id'];
        $stmt = $conn->prepare("DELETE FROM MenuItem WHERE menu_item_id = ? AND restaurant_id = ?");
        $stmt->bind_param("ii", $menu_item_id, $restaurant_id);
        
        if ($stmt->execute()) { $success_message = "✅ ลบเมนูสำเร็จแล้ว!"; } 
        else { $error_message = "⚠️ ลบเมนูไม่สำเร็จ: อาจมีออเดอร์ที่ใช้เมนูนี้อยู่ (" . $stmt->error . ")"; }
        $stmt->close();
    }
}


// 4. จัดการ GET Action (เพื่อดึงข้อมูลเมนูมาแก้ไข)
if ($restaurant_id && $_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $menu_item_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT menu_item_id, name, price, description, image_url FROM MenuItem WHERE menu_item_id = ? AND restaurant_id = ?");
    $stmt->bind_param("ii", $menu_item_id, $restaurant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $edit_item = $result->fetch_assoc();
    $stmt->close();
    
    if (!$edit_item) { $error_message = "ไม่พบรายการเมนูที่ต้องการแก้ไข"; }
}


// 5. ดึงรายการเมนูทั้งหมดของร้าน
if ($restaurant_id) {
    $stmt = $conn->prepare("SELECT menu_item_id, name, price, description, image_url FROM MenuItem WHERE restaurant_id = ? ORDER BY menu_item_id ASC");
    $stmt->bind_param("i", $restaurant_id);
    $stmt->execute();
    $menu_items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการเมนูอาหาร</title>
    <style>
        /* CSS ที่ถูกเพิ่ม/แก้ไขสำหรับ Card View */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #ff9800; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 1200px; margin: 35px auto; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #00b14f; padding-bottom: 10px; margin-top: 0; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
        .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .debug { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; background-color: #e3f2fd; color: #1e88e5; border: 1px solid #bbdefb; }

        /* Form Styling */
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
        
        /* New: Menu Grid Layout */
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); /* 3 คอลัมน์สำหรับหน้าจอใหญ่ */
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
        .menu-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        }
        .menu-card img {
            width: 100%;
            height: 200px; /* กำหนดความสูงให้เท่ากัน */
            object-fit: cover;
            border-bottom: 1px solid #eee;
        }
        .card-content {
            padding: 15px;
        }
        .card-content h4 {
            margin-top: 0;
            margin-bottom: 5px;
            color: #ff5722;
            font-size: 1.3em;
        }
        .card-content p.price {
            font-size: 1.2em;
            color: #008f3f;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .card-content p.desc {
            font-size: 0.9em;
            color: #666;
            margin-bottom: 15px;
            height: 40px; /* จำกัดความสูงของคำอธิบาย */
            overflow: hidden;
        }
        .card-actions {
            display: flex;
            justify-content: space-between;
            padding-top: 10px;
            border-top: 1px dashed #eee;
        }
        .card-actions a, .card-actions button {
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            color: white;
            font-size: 0.9em;
            flex-grow: 1;
            text-align: center;
        }
        .card-actions a.edit-btn { background-color: #1a73e8; margin-right: 5px; }
        .card-actions button.delete-btn { background-color: #f44336; margin-left: 5px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🍽️ จัดการเมนูอาหาร</h1>
        <div>
            <a href="restaurant_dashboard.php">📊 Dashboard</a> 
            <a href="restaurant_login.php?logout=true">🚪 ออกจากระบบ</a>
        </div>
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

        <?php if ($restaurant_id): ?>
        <h2><?php echo $edit_item ? '✏️ แก้ไขเมนู' : '+ เพิ่มเมนูใหม่'; ?></h2>
        
        <form method="POST" action="menu_management.php" class="menu-form">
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
                <a href="menu_management.php" class="cancel-btn">ยกเลิก</a>
            <?php endif; ?>
        </form>

        <hr>
        
        <h2>รายการเมนูทั้งหมด</h2>

        <?php if (empty($menu_items)): ?>
            <p style="text-align: center; color: #555; font-size: 1.1em; padding: 30px; border: 1px dashed #ccc; border-radius: 8px;">📣 ยังไม่มีรายการอาหารในเมนู กรุณาใช้ฟอร์มด้านบนเพื่อเพิ่มเมนู</p>
        <?php else: ?>
            <div class="menu-grid">
                <?php foreach ($menu_items as $item): ?>
                    <div class="menu-card">
                        <img src="<?php echo htmlspecialchars($item['image_url'] ?? 'placeholder_food.jpg'); ?>" 
                             onerror="this.onerror=null;this.src='placeholder_food.jpg';" 
                             alt="<?php echo htmlspecialchars($item['name']); ?>">
                        <div class="card-content">
                            <h4><?php echo htmlspecialchars($item['name']); ?> <small>(ID: #<?php echo htmlspecialchars($item['menu_item_id']); ?>)</small></h4>
                            <p class="price"><?php echo number_format($item['price'], 2); ?> บาท</p>
                            <p class="desc"><?php echo htmlspecialchars($item['description'] ?? 'ไม่มีรายละเอียด'); ?></p>
                            <div class="card-actions">
                                <a href="menu_management.php?action=edit&id=<?php echo $item['menu_item_id']; ?>" class="edit-btn">แก้ไข</a>
                                <form method="POST" action="menu_management.php" style="display: inline-block; flex-grow: 1;">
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