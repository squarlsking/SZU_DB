<?php
// 用于初始化特色时令商店的示例数据
require_once __DIR__ . '/config/db.php';
$conn = get_db_connection();

// 找一个卖家账号
$sellerRes = $conn->query("SELECT id FROM users WHERE role='seller' LIMIT 1");
$seller = $sellerRes ? $sellerRes->fetch_assoc() : null;
if (!$seller) {
    die("请先创建至少一个卖家账号后再运行此脚本\n");
}
$sellerId = (int)$seller['id'];

$categories = [
    '春茶新芽', '时令水果', '地方小吃', '山货干货', '特色饮品'
];
foreach ($categories as $cat) {
    $stmt = $conn->prepare("INSERT IGNORE INTO categories (name) VALUES (?)");
    $stmt->bind_param('s', $cat);
    $stmt->execute();
    $stmt->close();
}

// 取出类别映射
$catMap = [];
$resCat = $conn->query("SELECT id, name FROM categories");
if ($resCat) {
    while ($r = $resCat->fetch_assoc()) {
        $catMap[$r['name']] = (int)$r['id'];
    }
    $resCat->close();
}

$products = [
    ['category' => '春茶新芽', 'name' => '明前龙井 2025 头采', 'price' => 188.00, 'desc' => '杭州狮峰山头采嫩芽，清香回甘，250g 礼盒装'],
    ['category' => '春茶新芽', 'name' => '安吉白茶 明前一级', 'price' => 156.00, 'desc' => '竹林高山白茶，鲜爽甘甜，200g 袋装'],
    ['category' => '时令水果', 'name' => '云南冰糖心苹果（当季）', 'price' => 68.00, 'desc' => '精选中大果 5kg 装，脆甜多汁'],
    ['category' => '时令水果', 'name' => '海南妃子笑荔枝', 'price' => 98.00, 'desc' => '冷链鲜达，带枝叶 3kg 装'],
    ['category' => '地方小吃', 'name' => '潮汕手打牛肉丸', 'price' => 79.00, 'desc' => '传统工艺现打，弹牙多汁，1kg 真空装'],
    ['category' => '地方小吃', 'name' => '武汉热干面组合', 'price' => 45.00, 'desc' => '5 份装，内含芝麻酱、辣萝卜丁'],
    ['category' => '山货干货', 'name' => '宁夏枸杞（特优级）', 'price' => 58.00, 'desc' => '颗粒饱满，甜润不燥，500g 袋装'],
    ['category' => '山货干货', 'name' => '东北黑木耳（秋木耳）', 'price' => 66.00, 'desc' => '肉厚脆嫩，山林地采，400g 袋装'],
    ['category' => '特色饮品', 'name' => '云南小粒咖啡（浅烘）', 'price' => 72.00, 'desc' => '日晒处理，花香果酸，250g 豆'],
    ['category' => '特色饮品', 'name' => '桂花乌梅汤浓缩', 'price' => 36.00, 'desc' => '古法熬制，开水兑饮，500ml 瓶装'],
];

$stmtProd = $conn->prepare("INSERT INTO products (category_id, seller_id, name, description, price, stock, status, image_url, created_at) VALUES (?,?,?,?,?,100,'active',NULL,NOW())");
foreach ($products as $p) {
    $cid = $catMap[$p['category']] ?? null;
    if (!$cid) continue;
    $stmtProd->bind_param('iissd', $cid, $sellerId, $p['name'], $p['desc'], $p['price']);
    $stmtProd->execute();
}
$stmtProd->close();

echo "种子数据写入完成，使用卖家ID={$sellerId}\n";
close_db_connection($conn);
?>
