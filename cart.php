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
$cart = $_SESSION['cart'] ?? [];
$total_amount = 0;
$restaurant_name = '';

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 2. จัดการการลบและการแก้ไขจำนวนสินค้า
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'remove' && isset($_POST['menu_item_id'])) {
        // ลบสินค้า
        $remove_id = (int)$_POST['menu_item_id'];
        if (isset($cart[$remove_id])) {
            unset($cart[$remove_id]);
            $_SESSION['cart'] = $cart;
        }
        header("Location: cart.php");
        exit();
    } elseif (isset($_POST['action']) && $_POST['action'] == 'update_qty' && isset($_POST['menu_item_id']) && isset($_POST['quantity'])) {
        // อัปเดตจำนวนสินค้า
        $update_id = (int)$_POST['menu_item_id'];
        $new_qty = (int)$_POST['quantity'];
        
        if ($new_qty <= 0) {
            // ถ้าจำนวนเป็น 0 หรือน้อยกว่า ให้ทำการลบ
            unset($cart[$update_id]);
        } elseif (isset($cart[$update_id])) {
            // อัปเดตจำนวน
            $cart[$update_id]['quantity'] = $new_qty;
        }
        $_SESSION['cart'] = $cart;
        header("Location: cart.php");
        exit();
    }
}

// 3. ดึงข้อมูลร้านอาหาร (ถ้ามีสินค้าในตะกร้า)
$cart = $_SESSION['cart'] ?? []; // โหลดตะกร้าใหม่หลังจาก POST
if (!empty($cart)) {
    // เนื่องจากทุกสินค้าในตะกร้ามาจากร้านเดียวกัน
    $restaurant_name = reset($cart)['restaurant_name'] ?? 'ไม่ทราบชื่อร้าน';
}

// 4. คำนวณยอดรวมและรวมราคาสินค้า
foreach ($cart as $item) {
    $total_amount += $item['price'] * $item['quantity'];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>ตะกร้าสินค้า</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 900px; margin: 35px auto; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #e0e0e0; padding-bottom: 10px; margin-top: 0; }
        .restaurant-info { font-size: 1.2em; color: #ff9800; margin-bottom: 20px; font-weight: bold; }
        
        /* --- Cart Item List --- */
        .cart-list { list-style: none; padding: 0; margin: 0; }
        .cart-item {
            display: grid;
            grid-template-columns: 3fr 1fr 1fr 1fr 0.5fr; /* ชื่อ | ราคา/หน่วย | จำนวน | ราคา | ลบ */
            gap: 15px;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px dashed #e0e0e0;
        }
        .cart-list-header {
            display: grid;
            grid-template-columns: 3fr 1fr 1fr 1fr 0.5fr;
            gap: 15px;
            font-weight: bold;
            padding-bottom: 10px;
            border-bottom: 2px solid #ccc;
            margin-bottom: 15px;
            color: #555;
        }

        .item-name { font-weight: bold; color: #333; font-size: 1.1em; }
        .item-price-unit, .item-total { text-align: right; }
        .item-total { font-weight: bold; color: #00b14f; }

        /* Quantity Control Styling */
        .qty-control { display: flex; align-items: center; justify-content: center; }
        .qty-btn {
            background-color: #ff9800;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            font-size: 1em;
            line-height: 1;
            margin: 0 5px;
        }
        .qty-btn:hover:not(:disabled) { background-color: #f57c00; }
        .qty-btn:disabled { background-color: #ccc; cursor: not-allowed; }
        .current-qty { font-weight: bold; margin: 0 5px; width: 20px; text-align: center; }
        .qty-form { display: contents; } /* ใช้ display:contents เพื่อให้ form ไม่รบกวน grid layout */
        
        .remove-btn {
            background-color: #f44336;
            color: white;
            border: none;
            padding: 5px 8px;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.2s;
            font-size: 0.9em;
        }
        .remove-btn:hover { background-color: #d32f2f; }

        /* --- Cart Summary --- */
        .summary { margin-top: 30px; padding-top: 20px; border-top: 2px solid #00b14f; }
        .summary-row {
            display: flex;
            justify-content: space-between;
            font-size: 1.3em;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .total-amount { color: #d84315; font-size: 1.6em; }
        
        .checkout-btn {
            background-color: #ff9800;
            color: white;
            padding: 15px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.2em;
            font-weight: bold;
            width: 100%;
            margin-top: 20px;
            transition: background-color 0.3s;
        }
        .checkout-btn:hover { background-color: #f57c00; }
        
        .empty-cart { text-align: center; padding: 40px; color: #888; font-size: 1.2em; border: 1px dashed #ccc; border-radius: 8px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🛒 ตะกร้าสินค้า</h1>
        <div>
            <a href="customer_dashboard.php">🏠 หน้าหลัก</a>
            <a href="logout.php">🚪 ออกจากระบบ</a>
        </div>
    </div>
    
    <div class="container">
        
        <?php if (!empty($cart)): ?>
            
            <p class="restaurant-info">ร้าน: **<?php echo htmlspecialchars($restaurant_name); ?>**</p>

            <div class="cart-list-header">
                <div>รายการอาหาร</div>
                <div style="text-align: right;">ราคา/หน่วย</div>
                <div style="text-align: center;">จำนวน</div>
                <div style="text-align: right;">ราคารวม</div>
                <div>จัดการ</div>
            </div>

            <ul class="cart-list">
                <?php foreach ($cart as $item_id => $item): ?>
                    <li class="cart-item">
                        <div class="item-info">
                            <span class="item-name"><?php echo htmlspecialchars($item['name']); ?></span>
                        </div>
                        <div class="item-price-unit">
                            <?php echo number_format($item['price'], 2); ?> บาท
                        </div>
                        
                        <div class="qty-control">
                            <form method="POST" action="cart.php" class="qty-form">
                                <input type="hidden" name="action" value="update_qty">
                                <input type="hidden" name="menu_item_id" value="<?php echo $item_id; ?>">
                                <input type="hidden" name="quantity" value="<?php echo $item['quantity'] - 1; ?>">
                                <button type="submit" class="qty-btn minus-btn" <?php echo $item['quantity'] <= 1 ? 'disabled' : ''; ?>>-</button>
                            </form>
                            
                            <span class="current-qty"><?php echo $item['quantity']; ?></span>
                            
                            <form method="POST" action="cart.php" class="qty-form">
                                <input type="hidden" name="action" value="update_qty">
                                <input type="hidden" name="menu_item_id" value="<?php echo $item_id; ?>">
                                <input type="hidden" name="quantity" value="<?php echo $item['quantity'] + 1; ?>">
                                <button type="submit" class="qty-btn plus-btn">+</button>
                            </form>
                        </div>
                        <div class="item-total">
                            <?php echo number_format($item['price'] * $item['quantity'], 2); ?> บาท
                        </div>

                        <div>
                            <form method="POST" action="cart.php">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="menu_item_id" value="<?php echo $item_id; ?>">
                                <button type="submit" class="remove-btn">ลบ</button>
                            </form>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            
            <div class="summary">
                <div class="summary-row">
                    <span>ยอดรวมสินค้า</span>
                    <span><?php echo number_format($total_amount, 2); ?> บาท</span>
                </div>
                <div class="summary-row total-amount">
                    <span>รวมทั้งหมด</span>
                    <span><?php echo number_format($total_amount, 2); ?> บาท</span>
                </div>
                
                <a href="checkout.php" class="checkout-btn">
                    ดำเนินการชำระเงิน
                </a>
            </div>

        <?php else: ?>
            <div class="empty-cart">
                ตะกร้าสินค้าว่างเปล่า 😿
            </div>
            <a href="customer_dashboard.php" class="checkout-btn" style="background-color: #00b14f;">
                เลือกซื้ออาหาร
            </a>
        <?php endif; ?>
    </div>
</body>
</html>