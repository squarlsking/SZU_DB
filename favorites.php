<?php
/**
 * 收藏夹：用户收藏商品管理
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$uid = (int)$_SESSION['user_id'];

// 创建收藏表
$conn->query("CREATE TABLE IF NOT EXISTS favorites (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_user_product (user_id, product_id),
  CONSTRAINT fk_fav_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_fav_product FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户收藏';");

// 处理收藏操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $productId = (int)($_POST['product_id'] ?? 0);
    
    if ($action === 'remove' && $productId > 0) {
        $stmt = $conn->prepare("DELETE FROM favorites WHERE user_id=? AND product_id=?");
        $stmt->bind_param('ii', $uid, $productId);
        $stmt->execute();
        $stmt->close();
    }
    header('Location: favorites.php');
    exit;
}

// 查询收藏商品
$sql = "SELECT p.id, p.name, p.price, p.image_url, p.status, c.name AS category_name
        FROM favorites f
        JOIN products p ON f.product_id = p.id
        JOIN categories c ON p.category_id = c.id
        WHERE f.user_id = ?
        ORDER BY f.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $uid);
$stmt->execute();
$favorites = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>我的收藏 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar('my'); ?>

<div class="container py-4">
  <h3 class="mb-3">我的收藏</h3>
  <?php if (empty($favorites)): ?>
    <div class="alert alert-info">暂无收藏，去<a href="index.php">逛逛</a>吧。</div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($favorites as $fav): ?>
        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
          <div class="card h-100 shadow-sm">
            <?php if (!empty($fav['image_url'])): ?>
              <img src="<?php echo htmlspecialchars($fav['image_url']); ?>" class="card-img-top" alt="商品图片">
            <?php else: ?>
              <div class="card-img-top bg-light d-flex align-items-center justify-content-center text-muted" style="height:200px;font-size:0.875rem;">暂无图片</div>
            <?php endif; ?>
            <div class="card-body d-flex flex-column">
              <h5 class="card-title"><?php echo htmlspecialchars($fav['name']); ?></h5>
              <div class="mb-2"><span class="badge bg-info"><?php echo htmlspecialchars($fav['category_name']); ?></span></div>
              <div class="fs-5 text-danger mb-2">¥<?php echo number_format((float)$fav['price'], 2); ?></div>
              <div class="mt-auto d-flex gap-2">
                <a class="btn btn-outline-primary btn-sm" href="product.php?id=<?php echo (int)$fav['id']; ?>">查看</a>
                <form method="post" action="favorites.php" class="d-inline">
                  <input type="hidden" name="action" value="remove">
                  <input type="hidden" name="product_id" value="<?php echo (int)$fav['id']; ?>">
                  <button class="btn btn-outline-danger btn-sm" type="submit">取消收藏</button>
                </form>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
