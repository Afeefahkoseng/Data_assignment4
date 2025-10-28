<?php
// 1. Database Connection Settings
$servername = "localhost";
$username = "root"; // XAMPP default user
$password = "";     // XAMPP default password (empty)
$dbname = "food_delivery_mvp";

// 2. Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// 3. Check connection
if ($conn->connect_error) {
    // If connection fails, display error and stop execution
    die("Connection failed: " . $conn->connect_error);
}

// 4. Query to fetch comprehensive restaurant and menu details
$sql = "
    SELECT 
        R.restaurant_id,
        R.name AS restaurant_name,
        C.name AS cuisine_type,
        R.address,
        MI.name AS item_name,
        MI.price
    FROM 
        Restaurant R
    JOIN 
        CuisineType C ON R.cuisine_type_id = C.cuisine_type_id
    JOIN 
        MenuItem MI ON R.restaurant_id = MI.restaurant_id
    ORDER BY 
        R.restaurant_id, MI.price DESC
";
$result = $conn->query($sql);

$data = []; // Array to structure the data for display
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $id = $row['restaurant_id'];
        if (!isset($data[$id])) {
            // Structure data by restaurant ID
            $data[$id] = [
                'name' => $row['restaurant_name'],
                'cuisine' => $row['cuisine_type'],
                'address' => $row['address'],
                'menu' => []
            ];
        }
        // Add menu item details
        $data[$id]['menu'][] = [
            'item_name' => $row['item_name'],
            'price' => $row['price']
        ];
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grab/LINE MAN: Database Report</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; margin: 0; padding: 20px; }
        .container { max-width: 1000px; margin: auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1); }
        h1 { color: #00b14f; text-align: center; margin-bottom: 30px; }
        .restaurant { border: 2px solid #00b14f; padding: 20px; margin-bottom: 30px; border-radius: 8px; background: #fff; }
        .restaurant h2 { color: #333; margin-top: 0; border-bottom: 1px solid #ddd; padding-bottom: 10px; }
        .details { font-size: 0.95em; color: #555; margin-bottom: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #e9ecef; color: #333; }
        .price { text-align: right; font-weight: bold; color: #dc3545; }
        .alert { padding: 15px; background-color: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; border-radius: 5px; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🍜 รายงานฐานข้อมูล Food Ordering System</h1>
        
        <?php if (!empty($data)): ?>
            <?php foreach ($data as $res_id => $res_details): ?>
                <div class="restaurant">
                    <h2><?php echo htmlspecialchars($res_details['name']); ?></h2>
                    <div class="details">
                        **ประเภทอาหาร:** <?php echo htmlspecialchars($res_details['cuisine']); ?> | 
                        **ที่ตั้ง:** *<?php echo htmlspecialchars($res_details['address']); ?>*
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>รายการเมนู (Menu Item)</th>
                                <th style="text-align: right;">ราคา (Price)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($res_details['menu'] as $item): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                <td class="price"><?php echo number_format($item['price'], 2); ?> บาท</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="alert">
                ⚠️ **ไม่พบข้อมูลร้านอาหารในฐานข้อมูล** <p>โปรดตรวจสอบว่า MySQL ทำงานอยู่และคุณได้รันโค้ด DDL และ Seed Data ใน Workshop 3 แล้ว</p>
            </div>
        <?php endif; ?>

    </div>
</body>
</html>