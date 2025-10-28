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
// กำหนดค่าเริ่มต้นเป็น null
$restaurant_id = null; 
$restaurant_name = '';
$customer_addresses = [];
$error_message = '';
$success_message = '';

// 1. Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 2. ดึงค่า restaurant_id และ restaurant_name จากตะกร้าทันที 
if (!empty($cart)) {
    // ดึงข้อมูล Item ตัวแรกในตะกร้า (เนื่องจากทุก Item ควรมาจากร้านเดียวกัน)
    $restaurant_item_data = reset($cart); 
    // ตรวจสอบและดึง restaurant_id
    $restaurant_id = $restaurant_item_data['restaurant_id'] ?? 0;
    $restaurant_name = $restaurant_item_data['restaurant_name'] ?? 'ไม่ทราบชื่อร้าน'; 
}

// 3. ตรวจสอบตะกร้าสินค้าและความถูกต้องของ restaurant_id ก่อนดำเนินการต่อ
if (empty($cart)) {
    header("Location: cart.php");
    exit();
}

if ($restaurant_id == 0) {
    $error_message = "⚠️ การสั่งซื้อล้มเหลว: ไม่พบข้อมูลร้านอาหารในตะกร้าสินค้า กรุณาล้างตะกร้าและสั่งซื้อใหม่";
}

// --- FUNCTION: จัดการการเพิ่มที่อยู่ใหม่ ---
function handle_add_address($conn, $customer_id) {
    global $error_message, $success_message;
    $address_detail = trim($_POST['new_address_detail']);
    $label = trim($_POST['new_label']);
    
    if (!empty($address_detail)) {
        $latitude = 0.00000000;
        $longitude = 0.00000000;
        
        $stmt = $conn->prepare("INSERT INTO CustomerAddress (customer_id, address_detail, label, latitude, longitude) VALUES (?, ?, ?, ?, ?)");
        
        if ($stmt === FALSE) {
            $error_message = "⚠️ Prepare Failed (Add Address): " . $conn->error;
        } else {
            $stmt->bind_param("issdd", $customer_id, $address_detail, $label, $latitude, $longitude);
            if ($stmt->execute()) {
                // Redirect เพื่อให้ข้อมูลที่อยู่ถูกดึงมาแสดงใน Dropdown ทันที
                header("Location: checkout.php?msg=add_success");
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
// -------------------------------------------------------------------


// 4. จัดการ POST Action (เพิ่มที่อยู่ใหม่ หรือ ยืนยันออเดอร์)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'add_new_address') {
        handle_add_address($conn, $customer_id);
    } 
    
    if ($_POST['action'] == 'place_order') {
        $delivery_address_id = (int)$_POST['delivery_address_id'];
        $special_instructions = trim($_POST['special_instructions']);

        // *** จุดแก้ไขปัญหาที่ 2: คำนวณยอดรวมใหม่ก่อนบันทึก! ***
        $total_amount = 0; 
        foreach ($cart as $item) {
            $total_amount += $item['price'] * $item['quantity'];
        }
        // *******************************************************


        if ($restaurant_id == 0) {
             $error_message = "⚠️ การสั่งซื้อล้มเหลว: ไม่พบข้อมูลร้านอาหาร (restaurant_id) ในตะกร้า";
        } elseif (empty($delivery_address_id)) {
            $error_message = "กรุณาเลือกที่อยู่สำหรับจัดส่ง";
        } else {
            // ดำเนินการสั่งซื้อด้วย Transaction
            $conn->begin_transaction();
            
            try {
                // A. Insert into Order
                $status = 'PENDING'; 
                $order_date = date('Y-m-d H:i:s');
                
                $stmt_order = $conn->prepare("INSERT INTO `Order` (customer_id, restaurant_id, order_time, total_amount, status, special_instructions, delivery_address_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                
                if ($stmt_order === FALSE) {
                    throw new Exception("Error preparing Order INSERT: " . $conn->error);
                }

                // $total_amount ถูกใช้ด้วยค่าที่คำนวณใหม่แล้ว
                $stmt_order->bind_param("iisdssi", $customer_id, $restaurant_id, $order_date, $total_amount, $status, $special_instructions, $delivery_address_id);
                
                if (!$stmt_order->execute()) {
                    throw new Exception("Error creating order: " . $stmt_order->error);
                }
                $order_id = $conn->insert_id;
                $stmt_order->close();
                
                // B. Insert into OrderDetail
                $stmt_detail = $conn->prepare("INSERT INTO OrderDetail (order_id, menu_item_id, quantity, notes) VALUES (?, ?, ?, ?)");
                
                foreach ($cart as $item_id => $item) {
                    $item_qty = $item['quantity'];
                    $item_notes = $item['notes'] ?? NULL; 
                    
                    $stmt_detail->bind_param("iiis", $order_id, $item_id, $item_qty, $item_notes);
                    if (!$stmt_detail->execute()) {
                        throw new Exception("Error inserting order detail: " . $stmt_detail->error);
                    }
                }
                $stmt_detail->close();
                
                // C. Commit Transaction & Clear Cart
                $conn->commit();
                unset($_SESSION['cart']);
                
                header("Location: customer_orders.php?order_id={$order_id}");
                exit();

            } catch (Exception $e) {
                $conn->rollback();
                $error_message = "⚠️ การสั่งซื้อล้มเหลว: " . $e->getMessage(); 
            }
        }
    }
}


// 5. ตรวจสอบ message ที่ส่งมาจากการ redirect
if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'add_success') {
        $success_message = "✅ เพิ่มที่อยู่ใหม่สำเร็จ! กรุณาเลือกที่อยู่ใหม่จาก Dropdown";
    }
}


// 6. ดึงรายการที่อยู่ของลูกค้า
$stmt_addr = $conn->prepare("SELECT address_id, address_detail, label FROM CustomerAddress WHERE customer_id = ?");

if (!$stmt_addr) {
    die("Prepare Query Failed (Checkout - Address): " . $conn->error);
}

$stmt_addr->bind_param("i", $customer_id);
$stmt_addr->execute();
$customer_addresses = $stmt_addr->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_addr->close();


// 7. คำนวณยอดรวม (สำหรับแสดงผลบนหน้า HTML)
foreach ($cart as $item) {
    // ไม่ต้องทำซ้ำ เพราะถูกคำนวณในบล็อก POST แล้ว แต่หากต้องการแสดงผลในกรณีที่ไม่มี POST ก็ต้องคำนวณไว้
    // แต่เพื่อให้แน่ใจว่าตัวแปร total_amount มีค่าสำหรับการแสดงผล HTML หากไม่มี POST action เกิดขึ้น ให้รันส่วนนี้
    // หมายเหตุ: โค้ดเดิมที่ให้มาก็ทำแบบนี้อยู่แล้ว จึงไม่จำเป็นต้องแก้ไขส่วนนี้
    // $total_amount += $item['price'] * $item['quantity'];
    // *หากคุณต้องการให้โค้ดตรงตามที่แนะนำ ให้ลบบล็อก foreach ด้านล่างนี้ออก และปล่อยให้การคำนวณในบล็อก POST ทำงานแทน*
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>สรุปและยืนยันออเดอร์</title>
    <style>
        body { font-family: 'Avenir', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f7f9fb; margin: 0; padding: 0; }
        .header { background-color: #00b14f; color: white; padding: 18px 40px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.8em; }
        .header a { color: white; text-decoration: none; font-weight: 600; margin-left: 25px; transition: opacity 0.2s; }
        .header a:hover { opacity: 0.8; }
        .container { max-width: 800px; margin: 35px auto; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); }
        h2 { color: #333; border-bottom: 2px solid #ff9800; padding-bottom: 10px; margin-top: 0; }
        
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; text-align: center; }
        .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .order-summary table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .order-summary th, .order-summary td { padding: 10px; text-align: left; border-bottom: 1px solid #eee; }
        .order-summary th { background-color: #f0f0f0; color: #333; }
        .summary-row { font-size: 1.2em; font-weight: bold; }
        .total-amount { color: #d84315; font-size: 1.4em; }

        /* Delivery Form */
        .delivery-form label { display: block; margin-top: 15px; font-weight: bold; color: #555; }
        .delivery-form select, .delivery-form textarea {
            width: 100%;
            padding: 10px;
            margin-top: 5px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 1em;
        }
        .place-order-btn {
            background-color: #00b14f;
            color: white;
            padding: 15px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.2em;
            font-weight: bold;
            width: 100%;
            margin-top: 30px;
            transition: background-color 0.3s;
        }
        .place-order-btn:hover { background-color: #008f3f; }
        
        .restaurant-info { font-size: 1.1em; color: #ff9800; margin-bottom: 20px; font-weight: bold; }
        
        /* Modal Styles */
        .modal {
            display: none; 
            position: fixed; 
            z-index: 10; 
            left: 0;
            top: 0;
            width: 100%; 
            height: 100%; 
            overflow: auto; 
            background-color: rgba(0,0,0,0.6); 
        }
        .modal-content {
            background-color: white;
            margin: 10% auto; 
            padding: 30px; 
            border: none; 
            border-radius: 10px;
            width: 90%; 
            max-width: 450px; 
            box-shadow: 0 10px 25px rgba(0,0,0,0.4);
            position: relative;
            animation-name: animatetop;
            animation-duration: 0.4s;
        }
        @keyframes animatetop {
            from {top:-300px; opacity:0} 
            to {top:0; opacity:1}
        }
        .close-btn {
            color: #aaa;
            float: right;
            font-size: 32px; 
            font-weight: bold;
            line-height: 1;
        }
        .close-btn:hover,
        .close-btn:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }
        .modal-content h3 {
            color: #00b14f;
            margin-top: 0;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .add-address-btn {
            background-color: #1a73e8;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9em;
            margin-left: 10px;
            transition: background-color 0.2s;
        }
        .add-address-btn:hover { background-color: #005aa3; }

    </style>
</head>
<body>
    <div class="header">
        <h1>สรุปและยืนยันออเดอร์</h1>
        <div>
            <a href="customer_dashboard.php">🏠 หน้าหลัก</a>
            <a href="cart.php">🛒 ตะกร้าสินค้า</a>
            <a href="profile.php">👤 ข้อมูลส่วนตัว</a>
        </div>
    </div>
    
    <div class="container">
        
        <?php if (!empty($error_message)): ?>
            <div class="alert error"><?php echo $error_message; ?></div>
        <?php endif; ?>
         <?php if (!empty($success_message)): ?>
            <div class="alert success"><?php echo $success_message; ?></div>
        <?php endif; ?>

        <p class="restaurant-info">ร้าน: **<?php echo htmlspecialchars($restaurant_name); ?>**</p>

        <div class="order-summary">
            <h2>รายการสินค้า</h2>
            <table>
                <thead>
                    <tr>
                        <th>รายการ</th>
                        <th style="text-align: right;">ราคา/หน่วย</th>
                        <th style="text-align: center;">จำนวน</th>
                        <th style="text-align: right;">ราคารวม</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // คำนวณยอดรวมสำหรับการแสดงผล HTML (ถ้าไม่มี POST action)
                    $total_amount_display = 0;
                    foreach ($cart as $item): 
                        $item_subtotal = $item['price'] * $item['quantity'];
                        $total_amount_display += $item_subtotal;
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['name']); ?></td>
                            <td style="text-align: right;"><?php echo number_format($item['price'], 2); ?></td>
                            <td style="text-align: center;"><?php echo $item['quantity']; ?></td>
                            <td style="text-align: right;"><?php echo number_format($item_subtotal, 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div style="text-align: right; margin-top: 15px;">
                <div class="summary-row">
                    รวมสินค้า: <span style="color: #333;"><?php echo number_format($total_amount_display, 2); ?> บาท</span>
                </div>
                <div class="summary-row total-amount">
                    รวมทั้งหมด (รอค่าจัดส่ง): <span><?php echo number_format($total_amount_display, 2); ?> บาท</span>
                </div>
            </div>
        </div>
        
        <form method="POST" action="checkout.php" class="delivery-form">
            <input type="hidden" name="action" value="place_order">

            <h2>ข้อมูลจัดส่ง</h2>
            
            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 15px;">
                <label for="delivery_address_id" style="flex-grow: 1; margin: 0; margin-bottom: 5px;">ที่อยู่สำหรับจัดส่ง:</label>
                <button type="button" class="add-address-btn" onclick="document.getElementById('addressModal').style.display='block'">+ เพิ่มที่อยู่ใหม่</button>
            </div>
            
            <select name="delivery_address_id" id="delivery_address_id" required>
                <option value="">-- เลือกที่อยู่ --</option>
                <?php foreach ($customer_addresses as $addr): ?>
                    <option value="<?php echo $addr['address_id']; ?>">
                        <?php 
                            echo htmlspecialchars($addr['address_detail'] . ' (' . $addr['label'] . ')'); 
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <?php if (empty($customer_addresses)): ?>
                <p style="color: red; margin-top: 5px;">⚠️ **กรุณาเลือกหรือเพิ่มที่อยู่จัดส่ง** ก่อนดำเนินการต่อ</p>
            <?php endif; ?>

            <label for="special_instructions">คำแนะนำพิเศษถึงร้านค้า/ไรเดอร์ (ถ้ามี):</label>
            <textarea name="special_instructions" id="special_instructions" rows="3" placeholder="เช่น ไม่ใส่ผักชี, โทรแจ้งก่อนมาถึง..."></textarea>
            
            <button type="submit" class="place-order-btn" <?php echo (empty($customer_addresses) || $restaurant_id == 0) ? 'disabled' : ''; ?>>
                ✅ ยืนยันการสั่งซื้อและชำระเงิน
            </button>
        </form>

    </div>

    <div id="addressModal" class="modal">
        <div class="modal-content">
            <span class="close-btn" onclick="document.getElementById('addressModal').style.display='none'">&times;</span>
            <h3>📍 เพิ่มที่อยู่ใหม่</h3>
            <form method="POST" action="checkout.php">
                <input type="hidden" name="action" value="add_new_address">
                
                <label for="new_address_detail">รายละเอียดที่อยู่เต็ม:</label>
                <textarea name="new_address_detail" id="new_address_detail" rows="3" required placeholder="เช่น 45/1 Home Office, Thonglor"></textarea>
                
                <label for="new_label">ชื่อเรียกที่อยู่:</label>
                <input type="text" name="new_label" id="new_label" required placeholder="เช่น บ้าน">
                
                <button type="submit" style="background-color: #00b14f; color: white; padding: 10px; border: none; border-radius: 5px; margin-top: 20px; width: 100%; font-weight: bold;">บันทึกที่อยู่</button>
            </form>
        </div>
    </div>

</body>
</html>