<?php
/**
 * 猜你喜欢：推荐页面
 * 推荐算法暂简化为：
 * - 浏览历史同类商品
 * - 热销商品
 * - 随机推荐
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

$uid = $_SESSION['user_id'] ?? 0;

// 建立浏览记录表（用于推荐算法）
$conn->query("CREATE TABLE IF NOT EXISTS product_views (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pv_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_pv_product FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品浏览记录';");

$products = [];

if ($uid > 0) {
  // 【推荐策略1】用户浏览过的商品所在类别，推荐同类的其他商品
  $sql = "SELECT DISTINCT p.id, p.name, p.price, p.image_url, p.stock, c.name AS category_name, u.username AS seller_name
          FROM products p
          JOIN categories c ON p.category_id = c.id
          JOIN users u ON p.seller_id = u.id
          WHERE p.status = 'active' AND p.category_id IN (
            SELECT DISTINCT category_id FROM products WHERE id IN (
              SELECT product_id FROM product_views WHERE user_id = ? LIMIT 10
            )
          ) AND p.id NOT IN (
            SELECT product_id FROM product_views WHERE user_id = ?
          )
          ORDER BY p.created_at DESC
          LIMIT 12";
  
  $stmt = $conn->prepare($sql);
  if ($stmt) {
    $stmt->bind_param('ii', $uid, $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $products[] = $row;
    $stmt->close();
  }
}

// 【推荐策略2】如果用户推荐不足8个，补充热销商品（按订单数排序）
if (count($products) < 8) {
  $excludeIds = array_column($products, 'id');
  $excludeIds[] = 0;
  $idList = implode(',', $excludeIds);
  
  $sql = "SELECT p.id, p.name, p.price, p.image_url, p.stock, c.name AS category_name, u.username AS seller_name,
                 COUNT(od.id) AS sales_count
          FROM products p
          LEFT JOIN categories c ON p.category_id = c.id
          LEFT JOIN users u ON p.seller_id = u.id
          LEFT JOIN order_details od ON p.id = od.product_id
          WHERE p.status = 'active' AND p.id NOT IN ({$idList})
          GROUP BY p.id
          ORDER BY sales_count DESC, p.created_at DESC
          LIMIT " . (12 - count($products));
  
  $res = $conn->query($sql);
  if ($res) {
    while ($row = $res->fetch_assoc()) $products[] = $row;
    $res->close();
  }
}

// 【推荐策略3】如果仍不足8个，补充最新商品
if (count($products) < 8) {
  $excludeIds = array_column($products, 'id');
  $excludeIds[] = 0;
  $idList = implode(',', $excludeIds);
  
  $sql = "SELECT p.id, p.name, p.price, p.image_url, p.stock, c.name AS category_name, u.username AS seller_name
          FROM products p
          JOIN categories c ON p.category_id = c.id
          JOIN users u ON p.seller_id = u.id
          WHERE p.status = 'active' AND p.id NOT IN ({$idList})
          ORDER BY p.created_at DESC
          LIMIT " . (12 - count($products));
  
  $res = $conn->query($sql);
  if ($res) {
    while ($row = $res->fetch_assoc()) $products[] = $row;
    $res->close();
  }
}

// 记录浏览（若已登录）
if ($uid > 0 && isset($_GET['view_id'])) {
  $viewId = (int)$_GET['view_id'];
  $stmt = $conn->prepare("INSERT IGNORE INTO product_views (user_id, product_id) VALUES (?,?)");
  if ($stmt) {
    $stmt->bind_param('ii', $uid, $viewId);
    $stmt->execute();
    $stmt->close();
  }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>猜你喜欢 - 特色时令商店</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background-color: #f7f7f9; }
    .product-card img { object-fit: cover; height: 180px; }
  </style>
</head>
<body>
<?php render_navbar('recommend'); ?>

<div class="container py-4">
  <h3 class="mb-3">🎯 猜你喜欢</h3>
  
  <?php if (empty($products)): ?>
    <div class="alert alert-info">暂无推荐商品，请<a href="index.php">浏览商品</a>帮助我们了解你的偏好。</div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($products as $p): ?>
        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
          <div class="card product-card h-100 shadow-sm">
            <?php if (!empty($p['image_url'])): ?>
              <img src="<?php echo htmlspecialchars($p['image_url']); ?>" class="card-img-top" alt="商品图片">
            <?php else: ?>
              <div class="card-img-top bg-light d-flex align-items-center justify-content-center text-muted" style="height:180px;font-size:0.875rem;">暂无图片</div>
            <?php endif; ?>
            <div class="card-body d-flex flex-column">
              <h5 class="card-title text-truncate" title="<?php echo htmlspecialchars($p['name']); ?>"><?php echo htmlspecialchars($p['name']); ?></h5>
              <div class="mb-2">
                <span class="badge bg-info"><?php echo htmlspecialchars($p['category_name']); ?></span>
              </div>
              <p class="card-text text-muted" style="min-height: 48px;">卖家：<?php echo htmlspecialchars($p['seller_name']); ?></p>
              <div class="mt-auto d-flex align-items-center justify-content-between">
                <div class="fs-5 text-danger">¥<?php echo number_format((float)$p['price'], 2); ?></div>
                <div class="btn-group">
                  <a class="btn btn-outline-primary btn-sm" href="product.php?id=<?php echo (int)$p['id']; ?>">详情</a>
                  <form method="post" action="cart.php" class="d-inline">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                    <button class="btn btn-primary btn-sm" type="submit">加购</button>
                  </form>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<footer class="border-top py-4 mt-4">
  <div class="container text-center text-muted">© <?php echo date('Y'); ?> MarketProject</div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
