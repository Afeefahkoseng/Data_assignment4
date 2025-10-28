<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check: ตรวจสอบว่าเป็นผู้ใช้งานบทบาท 'Customer'
if ($_SESSION['user_role'] != 'Customer' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php"); // ต้องเป็นไฟล์ login/register ของคุณ
    exit();
}

$customer_id = $_SESSION['user_id'];
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$data = []; 
$params = [];
$types = "";

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { 
    die("Database Connection Failed: " . $conn->connect_error); 
}

// 2. Query to fetch restaurant and menu details
// ดึงข้อมูลหลักทั้งหมด แต่ใช้ GROUP BY เพื่อให้ได้ร้านค้าที่ถูกค้นหา
$sql = "
    SELECT 
        R.restaurant_id,
        R.name AS restaurant_name,
        C.name AS cuisine_type,
        R.address
    FROM 
        Restaurant R
    JOIN 
        CuisineType C ON R.cuisine_type_id = C.cuisine_type_id
    LEFT JOIN 
        MenuItem MI ON R.restaurant_id = MI.restaurant_id
";

$where_clauses = ["R.approval_status = 'APPROVED'"]; // เพิ่มเงื่อนไขร้านค้าที่อนุมัติแล้ว

if (!empty($search_term)) {
    $where_clauses[] = "(R.name LIKE ? OR C.name LIKE ?)";
    $search_param = "%" . $search_term . "%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ss"; 
}

if (!empty($where_clauses)) {
    $sql .= " WHERE " . implode(" AND ", $where_clauses);
}

// Group By เพื่อไม่ให้ซ้ำร้านค้า (เอามาแค่ข้อมูลร้านหลักก่อน)
$sql .= " GROUP BY R.restaurant_id, R.name, C.name, R.address ORDER BY R.name ASC";

$stmt = $conn->prepare($sql);
if (!$stmt) { die("Prepare Query Failed: " . $conn->error); }

if (!empty($params)) {
    $bind_args = array_merge([$types], $params);
    $bind_args_refs = [];
    foreach ($bind_args as $key => &$value) {
        $bind_args_refs[$key] = &$value;
    }
    call_user_func_array([$stmt, 'bind_param'], $bind_args_refs);
}

if (!$stmt->execute()) { die("Execute Query Failed: " . $stmt->error); }

$result = $stmt->get_result();

$restaurant_ids = [];
while($row = $result->fetch_assoc()) {
    $id = $row['restaurant_id'];
    $data[$id] = [
        'name' => $row['restaurant_name'],
        'cuisine' => $row['cuisine_type'],
        'address' => $row['address'],
        'menu' => []
    ];
    $restaurant_ids[] = $id;
}
$stmt->close();

// 3. ดึงเมนูเด่นสำหรับร้านค้าที่แสดง (เพื่อประสิทธิภาพที่ดีกว่า)
if (!empty($restaurant_ids)) {
    $placeholders = implode(',', array_fill(0, count($restaurant_ids), '?'));
    $types_menu = str_repeat('i', count($restaurant_ids));
    
    // ดึงเมนูทั้งหมดของร้านที่แสดง (ใช้ LIMIT ใน PHP แทน SQL)
    $sql_menu = "
        SELECT 
            restaurant_id, 
            name AS item_name, 
            price
        FROM 
            MenuItem 
        WHERE 
            restaurant_id IN ($placeholders)
        ORDER BY 
            restaurant_id, price DESC
    ";

    $stmt_menu = $conn->prepare($sql_menu);
    if (!$stmt_menu) { die("Prepare Menu Query Failed: " . $conn->error); }
    
    $bind_args_menu = array_merge([$types_menu], $restaurant_ids);
    $bind_args_refs_menu = [];
    foreach ($bind_args_menu as $key => &$value) {
        $bind_args_refs_menu[$key] = &$value;
    }
    call_user_func_array([$stmt_menu, 'bind_param'], $bind_args_refs_menu);

    if (!$stmt_menu->execute()) { die("Execute Menu Query Failed: " . $stmt_menu->error); }
    
    $result_menu = $stmt_menu->get_result();
    
    while($row = $result_menu->fetch_assoc()) {
        $data[$row['restaurant_id']]['menu'][] = [
            'item_name' => $row['item_name'],
            'price' => $row['price']
        ];
    }
    $stmt_menu->close();
}


$conn->close();

/**
 * ฟังก์ชันใหม่: กำหนด Path รูปภาพตามชื่อเมนู (ใช้ URL ภายนอก/Hardcode)
 */
function get_menu_image_path($item_name) {
    // แปลงชื่อเมนูให้เป็นตัวพิมพ์เล็กและตัดช่องว่างเพื่อใช้ในการเปรียบเทียบ
    $name_lower = strtolower(trim($item_name));
    
    // กำหนดรูปภาพสำหรับเมนูเด่นๆ ตามที่ปรากฏในฐานข้อมูลของคุณ
    switch ($name_lower) {
        // เมนูจาก Spicy Thai Hut
        case 'green curry':
            return 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQHds5Udo06toWjsRQiEybmlW6ztGIE3skfXA&s';
        case 'pad thai':
            return 'https://upload.wikimedia.org/wikipedia/commons/3/39/Phat_Thai_kung_Chang_Khien_street_stall.jpg';
            
        // เมนูจาก Tokyo Sushi Bar
        case 'salmon nigiri':
            return 'https://aisforappleau.com/wp-content/uploads/2023/07/how-to-make-sushi-salmon-nigiri-6.jpg';
        case 'california roll':
            return 'https://images.immediate.co.uk/production/volatile/sites/30/2024/01/California-roll-a87199c.jpg';
            
        // เมนูอื่น ๆ 
        case 'ข้าวผัดกะเพรา':
        case 'ผัดกะเพรา':
            return 'https://img.wongnai.com/p/1920x0/2017/10/03/31f75dab7dbc494c967b10284ba3dd6b.jpg';
        case 'สเต็กเนื้อ':
        case 'beef steak':
            return 'https://www.kubeef.com/picsteak/image003.jpg';
        case 'ก๋วยเตี๋ยวเรือ':
            return 'https://cheewajit.com/app/uploads/2021/04/image-130-edited.png';
        
        default:
            // รูปภาพเริ่มต้นสำหรับเมนูที่ไม่มีการกำหนด
            // **ต้องแน่ใจว่า path นี้ถูกต้อง หรือใช้ URL ภายนอก/placeholder**
            return 'https://via.placeholder.com/50x50.png?text=Food'; 
    }
}

// คำนวณจำนวนสินค้าในตะกร้า (ถ้ามี)
$cart_item_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cart_item_count += $item['quantity'];
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>หน้าหลักลูกค้า - เลือกซื้ออาหาร</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 1200px; margin: 35px auto; padding: 0 30px 30px 30px; }
        h2 { color: #333; margin-bottom: 25px; border-bottom: 2px solid #e0e0e0; padding-bottom: 10px; }
        
        /* Search Bar Styling */
        .search-area { background-color: white; padding: 25px 30px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05); margin-bottom: 30px; }
        .search-area form { display: flex; max-width: 600px; margin: 0 auto; }
        .search-area input[type="text"] { 
            flex-grow: 1; 
            padding: 12px 15px; 
            border: 2px solid #00b14f; 
            border-radius: 8px 0 0 8px; 
            font-size: 1em;
        }
        .search-area button { 
            background-color: #ff9800; 
            color: white; 
            border: none; 
            padding: 12px 20px; 
            border-radius: 0 8px 8px 0; 
            cursor: pointer; 
            font-weight: bold; 
            transition: background-color 0.2s;
        }
        .search-area button:hover { background-color: #f57c00; }
        
        /* Restaurant Grid/Card Styling */
        .restaurant-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 30px; }
        .restaurant-card { 
            background: white; 
            border-radius: 12px; 
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); 
            transition: transform 0.3s, box-shadow 0.3s;
            overflow: hidden;
        }
        .restaurant-card:hover { 
            transform: translateY(-5px); 
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15); 
        }
        .card-header { padding: 15px; background-color: #e6f7e8; border-bottom: 1px solid #c8e6c9; }
        .card-header h3 { color: #00b14f; margin: 0; font-size: 1.5em; }
        .card-header .cuisine { font-size: 0.9em; color: #666; margin-top: 5px; }
        
        /* Menu Item with Image Styling */
        .menu-item {
            display: flex;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px dashed #eee;
        }
        .menu-item:last-child {
            border-bottom: none;
        }
        .menu-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 6px;
            margin-right: 10px;
            border: 1px solid #ddd;
        }
        .menu-details {
            flex-grow: 1;
        }
        .menu-name {
            font-size: 0.9em;
            color: #444;
        }
        .menu-price {
            text-align: right; 
            font-weight: bold; 
            color: #ff5722;
            font-size: 0.9em;
        }
        
        .card-body { padding: 15px; }
        .card-body .address { font-size: 0.9em; color: #999; margin-bottom: 15px; display: block; }
        .card-footer { padding: 15px; text-align: center; background-color: #f7f9fb; border-top: 1px solid #eee; }
        .view-menu-btn { 
            background-color: #ff9800; 
            color: white; 
            border: none; 
            padding: 10px 25px; 
            border-radius: 6px; 
            cursor: pointer; 
            font-weight: bold; 
            text-decoration: none; 
            display: inline-block; 
            transition: background-color 0.2s;
        }
        .view-menu-btn:hover { background-color: #f57c00; }
        .alert { padding: 15px; background-color: #fff3cd; border: 1px solid #ffeeba; color: #856404; border-radius: 6px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Grab/LINE MAN 🛵💨</h1>
        <div>
            <a href="customer_dashboard.php">🏠 หน้าหลัก</a>
            <a href="customer_orders.php">🛒 ออเดอร์ของฉัน</a>
            <a href="customer_profile.php">👤 ข้อมูลส่วนตัว</a>
            <a href="cart.php">ตะกร้า (<?php echo $cart_item_count; ?>)</a>
            <a href="logout.php">ออกจากระบบ</a>
        </div>
    </div>
    <div class="container">
        
        <div class="search-area">
            <form method="GET" action="customer_dashboard.php">
                <input type="text" name="search" placeholder="ค้นหาร้านอาหารหรือประเภทอาหาร (เช่น ไทย, เจ)" 
                       value="<?php echo htmlspecialchars($search_term); ?>">
                <button type="submit">ค้นหา</button>
            </form>
        </div>

        <h2>✨ ร้านอาหารที่เปิดให้บริการ</h2>
        
        <?php if (!empty($search_term)): ?>
            <p style="margin-bottom: 25px; font-weight: 600;">
                ผลการค้นหาสำหรับ: <span style="color: #ff5722;"><?php echo htmlspecialchars($search_term); ?></span>
            </p>
        <?php endif; ?>

        <?php if (count($data) > 0): ?>
            <div class="restaurant-grid">
                <?php foreach ($data as $res_id => $res_details): ?>
                    <div class="restaurant-card">
                        <div class="card-header">
                            <h3><?php echo htmlspecialchars($res_details['name']); ?></h3>
                            <div class="cuisine">ประเภท: <?php echo htmlspecialchars($res_details['cuisine']); ?></div>
                        </div>
                        
                        <div class="card-body">
                            <span class="address">📍 ที่ตั้ง: *<?php echo htmlspecialchars($res_details['address']); ?>*</span>
                            
                            <p style="font-weight: 600; color: #444; margin-bottom: 5px;">รายการเมนูเด่น:</p>
                            
                            <div class="menu-list">
                                <?php 
                                $menu_slice = array_slice($res_details['menu'], 0, 3);
                                if (empty($menu_slice)):
                                ?>
                                    <div style="text-align: center; color: #999; padding: 10px 0;">(ไม่มีเมนูในขณะนี้)</div>
                                <?php
                                else:
                                foreach ($menu_slice as $item): 
                                    // เรียกใช้ฟังก์ชัน Hardcode รูปภาพ
                                    $image_path = get_menu_image_path($item['item_name']);
                                ?>
                                    <div class="menu-item">
                                        <img src="<?php echo $image_path; ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>" class="menu-image">
                                        <div class="menu-details">
                                            <div class="menu-name"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                        </div>
                                        <div class="menu-price"><?php echo number_format($item['price'], 2); ?> บาท</div>
                                    </div>
                                <?php endforeach; 
                                endif;
                                ?>
                            </div>
                            </div>
                        
                        <div class="card-footer">
                            <a href="view_menu.php?restaurant_id=<?php echo $res_id; ?>" class="view-menu-btn">
                                ดูเมนูทั้งหมด &gt;&gt;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert">
                ⚠️ **ไม่พบร้านอาหารตามเงื่อนไขที่ค้นหา**
            </div>
        <?php endif; ?>
    </div>
</body>
</html>