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

// --- Initialization ---
$search_term = $_GET['search'] ?? '';
$search_role = $_GET['role'] ?? 'All';
$users_list = [];
$error_message = '';

// --- PHP LOGIC: ดึงข้อมูลผู้ใช้ (Search & Filter) ---

// ตารางและคอลัมน์ที่เกี่ยวข้อง
$user_tables = [
    'Customer' => ['id_col' => 'customer_id', 'name_col' => 'name', 'role' => 'Customer'],
    'Rider' => ['id_col' => 'rider_id', 'name_col' => 'name', 'role' => 'Rider'],
    'Restaurant' => ['id_col' => 'restaurant_id', 'name_col' => 'name', 'role' => 'Restaurant'],
    'Employee' => ['id_col' => 'employee_id', 'name_col' => 'name', 'role' => 'Employee']
];

foreach ($user_tables as $table => $info) {
    if ($search_role == 'All' || $search_role == $info['role']) {
        
        $sql = "SELECT {$info['id_col']} AS id, {$info['name_col']} AS name, '{$info['role']}' AS role FROM {$table} WHERE 1=1";
        
        // เพิ่มเงื่อนไขการค้นหาตามชื่อ
        if (!empty($search_term)) {
            $sql .= " AND {$info['name_col']} LIKE ?";
        }
        
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            if (!empty($search_term)) {
                $search_param = "%{$search_term}%";
                $stmt->bind_param("s", $search_param);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $users_list = array_merge($users_list, $result->fetch_all(MYSQLI_ASSOC));
            $stmt->close();
        } else {
            $error_message = "⚠️ ข้อผิดพลาดในการเตรียม Query สำหรับตาราง {$table}: " . $conn->error;
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>จัดการผู้ใช้ (Admin)</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #fce4ec; margin: 0; padding: 0; }
        .header { background-color: #e91e63; color: white; padding: 15px 40px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5em; }
        .container { max-width: 1200px; margin: 30px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 0 20px rgba(0, 0, 0, 0.05); }
        h2 { color: #ad1457; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-top: 0; }
        
        /* Search Form */
        .search-form { display: flex; gap: 10px; margin-bottom: 20px; align-items: center; }
        .search-form input[type="text"], .search-form select { padding: 10px; border: 1px solid #ccc; border-radius: 5px; }
        .search-form button { background-color: #4CAF50; color: white; padding: 10px 15px; border: none; border-radius: 5px; cursor: pointer; }
        .search-form button:hover { background-color: #45a049; }
        
        /* User Table */
        .user-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .user-table th, .user-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #eee; }
        .user-table th { background-color: #ffcdd2; color: #333; font-weight: 600; }
        .user-table tr:hover { background-color: #f8e5e7; }
        .user-actions a { color: #1e88e5; text-decoration: none; margin-right: 10px; }
        .user-actions a:hover { text-decoration: underline; }
        
        .role-badge { padding: 4px 8px; border-radius: 4px; font-size: 0.9em; font-weight: bold; }
        .role-Customer { background-color: #e3f2fd; color: #1e88e5; }
        .role-Rider { background-color: #c8e6c9; color: #388e3c; }
        .role-Restaurant { background-color: #fff8e1; color: #ffa000; }
        .role-Employee { background-color: #fce4ec; color: #ad1457; }

        .back-link { display: block; margin-top: 30px; text-align: center; font-size: 1.1em; }
    </style>
</head>
<body>
    <div class="header">
        <h1>👥 จัดการบัญชีผู้ใช้ (Admin)</h1>
        <a href="employee_dashboard.php" class="logout-btn">↩ กลับสู่หน้าหลัก Admin</a>
    </div>
    <div class="container">
        <h2>ค้นหาและจัดการผู้ใช้ทั้งหมด</h2>
        
        <?php if (!empty($error_message)): ?>
            <div style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 5px;"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <form method="GET" action="employee_user_management.php" class="search-form">
            <input type="text" name="search" placeholder="ค้นหาด้วยชื่อ..." value="<?php echo htmlspecialchars($search_term); ?>">
            <select name="role">
                <option value="All">ทุกบทบาท</option>
                <option value="Customer" <?php echo ($search_role == 'Customer' ? 'selected' : ''); ?>>ลูกค้า</option>
                <option value="Rider" <?php echo ($search_role == 'Rider' ? 'selected' : ''); ?>>ไรเดอร์</option>
                <option value="Restaurant" <?php echo ($search_role == 'Restaurant' ? 'selected' : ''); ?>>ร้านค้า</option>
                <option value="Employee" <?php echo ($search_role == 'Employee' ? 'selected' : ''); ?>>พนักงาน (Admin)</option>
            </select>
            <button type="submit">ค้นหา</button>
        </form>

        <?php if (empty($users_list)): ?>
            <p style="text-align: center; color: #777;">ไม่พบผู้ใช้ที่ตรงกับเงื่อนไขการค้นหา</p>
        <?php else: ?>
            <table class="user-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>ชื่อ</th>
                        <th>บทบาท</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users_list as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['id']); ?></td>
                            <td><?php echo htmlspecialchars($user['name']); ?></td>
                            <td><span class="role-badge role-<?php echo htmlspecialchars($user['role']); ?>"><?php echo htmlspecialchars($user['role']); ?></span></td>
                            <td class="user-actions">
                                <a href="admin_edit_user.php?role=<?php echo htmlspecialchars($user['role']); ?>&id=<?php echo htmlspecialchars($user['id']); ?>">แก้ไข</a>
                                <a href="#" onclick="alert('ฟังก์ชันลบบัญชีสำหรับ <?php echo htmlspecialchars($user['name']); ?> (<?php echo htmlspecialchars($user['role']); ?>) จะถูกสร้างในภายหลัง')">ลบ</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <a href="employee_dashboard.php" class="back-link">↩ กลับสู่หน้าหลัก Admin</a>
    </div>
</body>
</html>