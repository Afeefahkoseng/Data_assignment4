<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security Check
if ($_SESSION['user_role'] != 'Employee' || !isset($_SESSION['user_id'])) {
    header("Location: login_register.php");
    exit();
}
$user_name = $_SESSION['user_name'] ?? "พนักงาน";

// Database Connection
$conn = new mysqli("localhost", "root", "", "food_delivery_mvp");
if ($conn->connect_error) { die("Database Connection Failed: " . $conn->connect_error); }

// --- PHP LOGIC: ดึงข้อมูลรายงานสรุป (Metrics) ---
$reports = [];
$error = null;

try {
    // 1. ยอดขายรวมทั้งหมด (Total Revenue)
    $sql_revenue = "SELECT SUM(total_amount) AS total_revenue FROM `Order` WHERE status = 'DELIVERED'";
    $reports['total_revenue'] = $conn->query($sql_revenue)->fetch_assoc()['total_revenue'] ?? 0;

    // 2. จำนวนออเดอร์ทั้งหมด (Total Orders)
    $sql_orders = "SELECT COUNT(order_id) AS total_orders FROM `Order`";
    $reports['total_orders'] = $conn->query($sql_orders)->fetch_assoc()['total_orders'] ?? 0;
    
    // 3. จำนวนผู้ใช้ (Customers)
    $sql_customers = "SELECT COUNT(customer_id) AS total_customers FROM Customer";
    $reports['total_customers'] = $conn->query($sql_customers)->fetch_assoc()['total_customers'] ?? 0;

    // 4. จำนวนร้านค้าที่อนุมัติแล้ว (Approved Restaurants)
    $sql_restaurants = "SELECT COUNT(restaurant_id) AS approved_restaurants FROM Restaurant WHERE approval_status = 'APPROVED'";
    $reports['approved_restaurants'] = $conn->query($sql_restaurants)->fetch_assoc()['approved_restaurants'] ?? 0;

    // 5. สถิติไรเดอร์ (Rider Stats: จำนวนไรเดอร์ที่อนุมัติแล้ว และจำนวนงานที่ส่งมอบแล้ว)
    $sql_riders = "SELECT COUNT(rider_id) AS approved_riders FROM Rider WHERE approval_status = 'APPROVED'";
    $reports['approved_riders'] = $conn->query($sql_riders)->fetch_assoc()['approved_riders'] ?? 0;

    $sql_deliveries = "SELECT COUNT(order_id) AS completed_deliveries FROM `Order` WHERE status = 'DELIVERED'";
    $reports['completed_deliveries'] = $conn->query($sql_deliveries)->fetch_assoc()['completed_deliveries'] ?? 0;

} catch (\Throwable $th) {
    $error = "เกิดข้อผิดพลาดในการดึงรายงาน: " . $th->getMessage();
}

$conn->close();

/**
 * ฟังก์ชันช่วยแปลงค่าตัวเลขให้เป็นฟอร์แมตเงิน
 */
function format_money($amount) {
    return number_format($amount, 2) . ' บาท';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>รายงานระบบ (Admin)</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #fce4ec; margin: 0; padding: 0; }
        .header { background-color: #e91e63; color: white; padding: 15px 40px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5em; }
        .container { max-width: 1200px; margin: 30px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 0 20px rgba(0, 0, 0, 0.05); }
        h2 { color: #ad1457; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-top: 0; }
        .report-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 20px; }
        .report-card { background-color: #fff3e0; padding: 20px; border-radius: 8px; text-align: center; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05); }
        .report-card.revenue { background-color: #c8e6c9; }
        .report-card.orders { background-color: #bbdefb; }
        .report-card.users { background-color: #f0f4c3; }
        .report-card h3 { margin: 0 0 10px 0; color: #333; font-size: 1.1em; }
        .report-card p { font-size: 2.5em; font-weight: bold; margin: 0; color: #e91e63; }
        .back-link { display: block; margin-top: 30px; text-align: center; font-size: 1.1em; }
        .error-alert { background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 5px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📊 รายงานระบบ (Admin)</h1>
        <a href="employee_dashboard.php" class="logout-btn">↩ กลับสู่หน้าหลัก Admin</a>
    </div>
    <div class="container">
        <h2>ข้อมูลเชิงลึกและสถิติภาพรวม</h2>
        
        <?php if ($error): ?>
            <div class="error-alert">Error: <?php echo htmlspecialchars($error); ?></div>
        <?php else: ?>
            <div class="report-grid">
                
                <div class="report-card revenue">
                    <h3>ยอดขายรวม (เฉพาะออเดอร์ที่สำเร็จ)</h3>
                    <p><?php echo format_money($reports['total_revenue']); ?></p>
                </div>

                <div class="report-card orders">
                    <h3>จำนวนออเดอร์ทั้งหมด</h3>
                    <p><?php echo number_format($reports['total_orders']); ?> ออเดอร์</p>
                </div>
                
                <div class="report-card users">
                    <h3>จำนวนลูกค้าทั้งหมด</h3>
                    <p><?php echo number_format($reports['total_customers']); ?> ราย</p>
                </div>
                
                <div class="report-card">
                    <h3>ร้านค้าที่อนุมัติแล้ว</h3>
                    <p><?php echo number_format($reports['approved_restaurants']); ?> ร้าน</p>
                </div>

                <div class="report-card">
                    <h3>ไรเดอร์ที่อนุมัติแล้ว</h3>
                    <p><?php echo number_format($reports['approved_riders']); ?> คน</p>
                </div>

                <div class="report-card">
                    <h3>งานส่งมอบสำเร็จแล้ว</h3>
                    <p><?php echo number_format($reports['completed_deliveries']); ?> งาน</p>
                </div>
                
            </div>
        <?php endif; ?>
        
        <a href="employee_dashboard.php" class="back-link">↩ กลับสู่หน้าหลัก Admin</a>
    </div>
</body>
</html>