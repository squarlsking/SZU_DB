<?php
/**
 * 商品详情页：展示图片、价格、描述；底部显示相关推荐
 * 使用 Bootstrap 5 + 原生 mysqli
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['user_id'])) {
    $action = $_POST['action'] ?? '';
    $productId = (int)($_POST['product_id'] ?? 0);
    $uid = (int)$_SESSION['user_id'];
    
    if ($action === 'favorite' && $productId > 0) {
        $stmt = $conn->prepare("INSERT IGNORE INTO favorites (user_id, product_id) VALUES (?,?)");
        $stmt->bind_param('ii', $uid, $productId);
        $stmt->execute();
        $stmt->close();
    } elseif ($action === 'unfavorite' && $productId > 0) {
        $stmt = $conn->prepare("DELETE FROM favorites WHERE user_id=? AND product_id=?");
        $stmt->bind_param('ii', $uid, $productId);
        $stmt->execute();
        $stmt->close();
    }
    header('Location: product.php?id=' . $productId);
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die('参数错误：缺少商品ID');
}

// 查询商品详情（关联类别与卖家）
$sql = "SELECT p.id, p.name, p.description, p.price, p.stock, p.status, p.image_url,
         c.id AS category_id, c.name AS category_name,
         u.id AS seller_id, u.username AS seller_name
  FROM products p
  JOIN categories c ON p.category_id = c.id
  JOIN users u ON p.seller_id = u.id
  WHERE p.id = ? AND p.status = 'active'";
$stmt = $conn->prepare($sql);
if (!$stmt) die('查询准备失败：' . $conn->error);
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$product = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$product) {
    die('未找到该商品');
}

// 检查是否已收藏
$isFavorited = false;
if (!empty($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $stmtFav = $conn->prepare("SELECT 1 FROM favorites WHERE user_id=? AND product_id=?");
    $stmtFav->bind_param('ii', $uid, $id);
    $stmtFav->execute();
    $isFavorited = $stmtFav->get_result()->num_rows > 0;
    $stmtFav->close();
}

// 查询相关推荐（同类别，排除当前商品，最多4条）
$relSql = "SELECT id, name, price, image_url FROM products WHERE category_id = ? AND status='active' AND id <> ? ORDER BY created_at DESC LIMIT 4";
$stmt2 = $conn->prepare($relSql);
if (!$stmt2) die('查询准备失败：' . $conn->error);
$stmt2->bind_param('ii', $product['category_id'], $product['id']);
if (!$stmt2->execute()) die('查询执行失败：' . $stmt2->error);
$relRes = $stmt2->get_result();
$related = $relRes ? $relRes->fetch_all(MYSQLI_ASSOC) : [];
$stmt2->close();
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo htmlspecialchars($product['name']); ?> - 商品详情</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background-color: #f7f7f9; }
    .product-hero img { object-fit: cover; height: 320px; }
  </style>
</head>
<body>
<?php render_navbar('home'); ?>

<div class="container py-4">
  <div class="row">
    <div class="col-md-6 product-hero">
      <?php if (!empty($product['image_url'])): ?>
        <img class="w-100 rounded" src="<?php echo htmlspecialchars($product['image_url']); ?>" alt="商品图片">
      <?php else: ?>
        <div class="w-100 rounded bg-light d-flex align-items-center justify-content-center text-muted" style="height:320px;font-size:1.5rem;">暂无图片</div>
      <?php endif; ?>
    </div>
    <div class="col-md-6">
      <h2 class="fw-bold"><?php echo htmlspecialchars($product['name']); ?></h2>
      <div class="mb-2 text-muted">类别：<?php echo htmlspecialchars($product['category_name']); ?> | 卖家：<?php echo htmlspecialchars($product['seller_name']); ?></div>
      <div class="fs-3 text-danger mb-3">¥<?php echo number_format((float)$product['price'], 2); ?></div>
      <p class="lead">库存：<?php echo (int)$product['stock']; ?></p>
      <p class="">描述：<?php echo nl2br(htmlspecialchars($product['description'] ?? '暂无描述')); ?></p>

      <form method="post" action="cart.php" class="mt-3">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?php echo (int)$product['id']; ?>">
        <div class="input-group" style="max-width: 240px;">
          <span class="input-group-text">数量</span>
          <input type="number" name="quantity" class="form-control" value="1" min="1">
          <button class="btn btn-primary" type="submit">加入购物车</button>
        </div>
      </form>
      <?php if (!empty($_SESSION['user_id'])): ?>
        <form method="post" action="product.php" class="mt-2">
          <input type="hidden" name="product_id" value="<?php echo (int)$product['id']; ?>">
          <?php if ($isFavorited): ?>
            <button class="btn btn-outline-danger" name="action" value="unfavorite" type="submit">★ 取消收藏</button>
          <?php else: ?>
            <button class="btn btn-outline-warning" name="action" value="favorite" type="submit">☆ 收藏</button>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- 相关推荐 -->
  <div class="mt-5">
    <h4 class="mb-3">相关推荐</h4>
    <div class="row g-4">
      <?php if (empty($related)): ?>
        <div class="col-12"><div class="alert alert-info">暂无相关推荐。</div></div>
      <?php else: ?>
        <?php foreach ($related as $r): ?>
          <div class="col-12 col-sm-6 col-md-4 col-lg-3">
            <div class="card h-100 shadow-sm">
              <?php if (!empty($r['image_url'])): ?>
                <img src="<?php echo htmlspecialchars($r['image_url']); ?>" class="card-img-top" alt="商品图片" style="height:200px;object-fit:cover;">
              <?php else: ?>
                <div class="card-img-top bg-light d-flex align-items-center justify-content-center text-muted" style="height:200px;font-size:0.875rem;">暂无图片</div>
              <?php endif; ?>
              <div class="card-body d-flex flex-column">
                <h6 class="card-title text-truncate" title="<?php echo htmlspecialchars($r['name']); ?>"><?php echo htmlspecialchars($r['name']); ?></h6>
                <div class="mt-auto d-flex align-items-center justify-content-between">
                  <div class="text-danger fw-semibold">¥<?php echo number_format((float)$r['price'], 2); ?></div>
                  <a class="btn btn-outline-primary btn-sm" href="product.php?id=<?php echo (int)$r['id']; ?>">查看</a>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- 商品评价 -->
  <div class="mt-5">
    <h4 class="mb-3">商品评价</h4>
    <?php
      // 确保 reviews 表存在
      $conn->query("CREATE TABLE IF NOT EXISTS reviews (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        order_id BIGINT UNSIGNED NOT NULL,
        product_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        rating TINYINT NOT NULL,
        content TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
        CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品评价';");
      $page = max(1, (int)($_GET['page'] ?? 1));
      $pageSize = 5;
      $offset = ($page - 1) * $pageSize;
      // 统计
      $stmtStat = $conn->prepare("SELECT COUNT(*) AS c, AVG(rating) AS avg_rating FROM reviews WHERE product_id=?");
      $stmtStat->bind_param('i', $product['id']);
      $stmtStat->execute();
      $resStat = $stmtStat->get_result()->fetch_assoc();
      $stmtStat->close();
      $totalReviews = (int)($resStat['c'] ?? 0);
      $avgRating = $resStat['avg_rating'] ? round($resStat['avg_rating'], 1) : null;

      $rev = [];
      $stmtR = $conn->prepare("SELECT r.rating, r.content, r.created_at, u.username FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.product_id = ? ORDER BY r.created_at DESC LIMIT ?, ?");
      $stmtR->bind_param('iii', $product['id'], $offset, $pageSize);
      $stmtR->execute();
      $resR = $stmtR->get_result();
      if ($resR) $rev = $resR->fetch_all(MYSQLI_ASSOC);
      $stmtR->close();
    ?>
    <?php if ($totalReviews === 0): ?>
      <div class="alert alert-info">还没有评价，快来成为第一位评价者吧！</div>
    <?php else: ?>
      <div class="mb-2">平均评分：<?php echo $avgRating; ?>/5 （<?php echo $totalReviews; ?> 条）</div>
      <div class="text-muted small mb-2">评价来源：已完成的订单</div>
      <div class="list-group">
        <?php foreach ($rev as $rv): ?>
          <div class="list-group-item">
            <div class="d-flex justify-content-between">
              <strong><?php echo htmlspecialchars($rv['username']); ?></strong>
              <span class="text-warning"><?php echo str_repeat('★', (int)$rv['rating']); ?></span>
            </div>
            <div class="text-muted small"><?php echo htmlspecialchars($rv['created_at']); ?></div>
            <div><?php echo nl2br(htmlspecialchars($rv['content'])); ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php
        $totalPages = max(1, (int)ceil($totalReviews / $pageSize));
        if ($totalPages > 1):
      ?>
        <nav class="mt-3">
          <ul class="pagination pagination-sm">
            <?php for ($p=1; $p<=$totalPages; $p++): ?>
              <li class="page-item <?php echo $p===$page ? 'active' : ''; ?>">
                <a class="page-link" href="product.php?id=<?php echo (int)$product['id']; ?>&page=<?php echo $p; ?>">第 <?php echo $p; ?> 页</a>
              </li>
            <?php endfor; ?>
          </ul>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<footer class="border-top py-4 mt-4">
  <div class="container text-center text-muted">© <?php echo date('Y'); ?> MarketProject</div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
