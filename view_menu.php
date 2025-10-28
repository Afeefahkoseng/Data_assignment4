<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ตรวจสอบสิทธิ์การเข้าถึง (ต้องเป็น Customer)
if ($_SESSION['user_role'] != 'Customer' || !isset($_SESSION['user_id'])) {
    header("Location: customer_login.php");
    exit();
}

$restaurant_id = isset($_GET['restaurant_id']) ? (int)$_GET['restaurant_id'] : 0;
$restaurant_name = '';
$menu_items = [];
$error_message = '';
$success_message = '';

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 2. ฟังก์ชันกำหนด Path รูปภาพ (คัดลอกมาจาก customer_dashboard.php)
function get_menu_image_path($item_name) {
    $name_lower = strtolower(trim($item_name));
    switch ($name_lower) {
        case 'green curry':
            return 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQHds5Udo06toWjsRQiEybmlW6ztGIE3skfXA&s';
        case 'pad thai':
            return 'https://upload.wikimedia.org/wikipedia/commons/3/39/Phat_Thai_kung_Chang_Khien_street_stall.jpg';
        case 'salmon nigiri':
            return 'https://aisforappleau.com/wp-content/uploads/2023/07/how-to-make-sushi-salmon-nigiri-6.jpg';
        case 'california roll':
            return 'https://images.immediate.co.uk/production/volatile/sites/30/2024/01/California-roll-a87199c.jpg';
        default:
            return 'https://via.placeholder.com/100x100.png?text=Food'; 
    }
}


// 3. จัดการการเพิ่มสินค้าลงในตะกร้า (Add to Cart Logic)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add_to_cart') {
    
    $menu_item_id = (int)$_POST['menu_item_id'];
    $r_id = (int)$_POST['restaurant_id'];
    $name = trim($_POST['item_name']);
    $price = (float)$_POST['item_price'];
    $r_name = trim($_POST['restaurant_name']);
    $quantity = 1; 

    // ตรวจสอบว่าสินค้ามาจากร้านเดียวกันกับที่มีอยู่ในตะกร้าหรือไม่
    if (!empty($_SESSION['cart'])) {
        $first_item = reset($_SESSION['cart']);
        if ($first_item['restaurant_id'] != $r_id) {
            
            if (isset($_POST['confirm_clear']) && $_POST['confirm_clear'] == 'yes') {
                unset($_SESSION['cart']);
            } else {
                $error_message = "❌ คุณมีสินค้าจาก **{$first_item['restaurant_name']}** อยู่ในตะกร้าแล้ว! หากต้องการสั่งจาก **{$r_name}** โปรดยืนยันการล้างตะกร้า";
                goto fetch_menu; 
            }
        }
    }
    
    // หากตะกร้าว่างเปล่า หรือมาจากร้านเดียวกัน และผ่านการตรวจสอบแล้ว
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    
    // เพิ่ม/อัปเดตปริมาณสินค้า
    if (isset($_SESSION['cart'][$menu_item_id])) {
        $_SESSION['cart'][$menu_item_id]['quantity'] += $quantity;
    } else {
        $_SESSION['cart'][$menu_item_id] = [
            'menu_item_id' => $menu_item_id,
            'name' => $name,
            'price' => $price,
            'quantity' => $quantity,
            'restaurant_id' => $r_id,
            'restaurant_name' => $r_name 
        ];
    }

    $success_message = "✅ เพิ่ม **{$name}** ลงในตะกร้าแล้ว!";
    // ป้องกันการส่งซ้ำ: Redirect กลับไปที่หน้าเมนูเดิม
    // header("Location: view_menu.php?restaurant_id={$r_id}");
    // exit();
}


fetch_menu:

// 4. ดึงข้อมูลร้านอาหารและเมนู
if ($restaurant_id > 0) {
    // ดึงชื่อร้านอาหาร
    $stmt_res = $conn->prepare("SELECT name FROM Restaurant WHERE restaurant_id = ?");
    if (!$stmt_res) { die("Prepare Restaurant Query Failed: " . $conn->error); }
    $stmt_res->bind_param("i", $restaurant_id);
    $stmt_res->execute();
    $result_res = $stmt_res->get_result();
    if ($row = $result_res->fetch_assoc()) {
        $restaurant_name = $row['name'];
    }
    $stmt_res->close();

    // ดึงรายการเมนู
    $stmt_menu = $conn->prepare("SELECT menu_item_id, name, price, description, image_url FROM MenuItem WHERE restaurant_id = ? ORDER BY menu_item_id ASC");
    if (!$stmt_menu) { die("Prepare Menu Query Failed: " . $conn->error); }
    $stmt_menu->bind_param("i", $restaurant_id);
    $stmt_menu->execute();
    $menu_items = $stmt_menu->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_menu->close();
}

// คำนวณจำนวนสินค้าในตะกร้า
$cart_item_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_item_count += $item['quantity'];
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($restaurant_name); ?> - เมนูทั้งหมด</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 1000px; margin: 35px auto; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #00b14f; padding-bottom: 10px; margin-top: 0; font-size: 2em; }
        
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; margin-top: 20px; }
        .menu-item {
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s;
        }
        .menu-item:hover { transform: translateY(-5px); box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1); }
        
        .item-content { padding: 15px; }
        .item-content h3 { color: #d84315; margin-top: 0; margin-bottom: 8px; font-size: 1.5em; }
        .item-content p { color: #666; font-size: 0.9em; margin-bottom: 15px; }
        .item-footer { display: flex; justify-content: space-between; align-items: center; padding-top: 10px; border-top: 1px solid #eee; }
        .item-price { font-size: 1.4em; font-weight: bold; color: #00b14f; }
        .add-to-cart-btn {
            background-color: #ff9800;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.3s;
        }
        .add-to-cart-btn:hover { background-color: #f57c00; }

        .menu-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
        }
        
        /* --- Alerts --- */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
        .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert.warning { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        
        .cart-icon {
            display: inline-block;
            background-color: #ff9800;
            color: white;
            padding: 10px 15px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            margin-left: 20px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>เมนูอาหาร: <?php echo htmlspecialchars($restaurant_name); ?></h1>
        <div>
            <a href="customer_dashboard.php">🏠 กลับหน้าร้านค้า</a>
            <a href="cart.php" class="cart-icon">
                🛒 ตะกร้า (<?php echo $cart_item_count; ?>)
            </a>
        </div>
    </div>
    <div class="container">
        
        <?php if (!empty($success_message)): ?>
            <div class="alert success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert error">
                <?php echo $error_message; ?>
                <form method="POST" action="view_menu.php?restaurant_id=<?php echo $restaurant_id; ?>" style="margin-top: 10px;">
                    <input type="hidden" name="action" value="add_to_cart">
                    <input type="hidden" name="menu_item_id" value="<?php echo $_POST['menu_item_id']; ?>">
                    <input type="hidden" name="item_name" value="<?php echo $_POST['item_name']; ?>">
                    <input type="hidden" name="item_price" value="<?php echo $_POST['item_price']; ?>">
                    <input type="hidden" name="restaurant_id" value="<?php echo $restaurant_id; ?>">
                    <input type="hidden" name="restaurant_name" value="<?php echo $restaurant_name; ?>">
                    <input type="hidden" name="confirm_clear" value="yes">
                    <button type="submit" class="add-to-cart-btn" style="background-color: #ff5722;">✅ ยืนยัน (ล้างตะกร้าเดิมและเพิ่ม)</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($restaurant_id == 0 || empty($menu_items)): ?>
            <div class="alert warning">⚠️ ไม่พบร้านอาหารหรือรายการอาหาร</div>
        <?php else: ?>
            <h2>รายการอาหารทั้งหมด</h2>
            <div class="menu-grid">
                <?php foreach ($menu_items as $item): ?>
                    <div class="menu-item">
                        <?php 
                            $image_path = get_menu_image_path($item['name']);
                        ?>
                        <img src="<?php echo $image_path; ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" class="menu-image">
                        <div class="item-content">
                            <h3><?php echo htmlspecialchars($item['name']); ?></h3>
                            <p><?php echo htmlspecialchars($item['description']); ?></p>
                            
                            <div class="item-footer">
                                <span class="item-price"><?php echo number_format($item['price'], 2); ?> บาท</span>
                                
                                <form method="POST" action="view_menu.php?restaurant_id=<?php echo $restaurant_id; ?>">
                                    <input type="hidden" name="action" value="add_to_cart">
                                    <input type="hidden" name="menu_item_id" value="<?php echo $item['menu_item_id']; ?>">
                                    <input type="hidden" name="item_name" value="<?php echo htmlspecialchars($item['name']); ?>">
                                    <input type="hidden" name="item_price" value="<?php echo $item['price']; ?>">
                                    <input type="hidden" name="restaurant_id" value="<?php echo $restaurant_id; ?>">
                                    <input type="hidden" name="restaurant_name" value="<?php echo htmlspecialchars($restaurant_name); ?>">
                                    <button type="submit" class="add-to-cart-btn">เพิ่มลงตะกร้า</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>