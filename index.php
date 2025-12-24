<?php
/**
 * 首页：商品列表（卡片布局），支持搜索与按类别筛选
 * 使用 Bootstrap 5 + 原生 mysqli
 * 中文注释，界面整洁美观
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

// 去重类别：保留同名的最小 ID，修正产品指向，并加唯一索引
try {
  $conn->begin_transaction();
  $dupRes = $conn->query("SELECT name, MIN(id) AS keep_id, GROUP_CONCAT(id) AS ids, COUNT(*) AS cnt FROM categories GROUP BY name HAVING cnt > 1");
  if ($dupRes) {
    while ($row = $dupRes->fetch_assoc()) {
      $keepId = (int)$row['keep_id'];
      $ids = array_map('intval', explode(',', $row['ids']));
      $removeIds = array_diff($ids, [$keepId]);
      if (!empty($removeIds)) {
        $idList = implode(',', $removeIds);
        $conn->query("UPDATE products SET category_id={$keepId} WHERE category_id IN ({$idList})");
        $conn->query("DELETE FROM categories WHERE id IN ({$idList})");
      }
    }
    $dupRes->close();
  }
  $idx = $conn->query("SHOW INDEX FROM categories WHERE Key_name='uniq_categories_name'");
  if ($idx && $idx->num_rows === 0) {
    $conn->query("ALTER TABLE categories ADD UNIQUE KEY uniq_categories_name(name)");
  }
  if ($idx) $idx->close();
  $conn->commit();
} catch (Exception $e) {
  $conn->rollback();
}

// 读取类别列表用于筛选
$categories = [];
$catSql = "SELECT id, name FROM categories ORDER BY name";
if ($res = $conn->query($catSql)) {
    while ($row = $res->fetch_assoc()) $categories[] = $row;
    $res->close();
}

// 处理筛选与搜索参数
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$categoryId = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 12; // 每页显示12个商品
$offset = ($page - 1) * $perPage;

// 动态构建查询（使用预处理语句）
$sql = "SELECT p.id, p.name, p.description, p.price, p.stock, p.status, p.image_url, c.name AS category_name, u.username AS seller_name
        FROM products p
        JOIN categories c ON p.category_id = c.id
        JOIN users u ON p.seller_id = u.id
        WHERE p.status = 'active'";
$countSql = "SELECT COUNT(*) AS total FROM products p WHERE p.status = 'active'";
$types = '';
$params = [];

if ($q !== '') {
    $sql .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $countSql .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $types .= 'ss';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($categoryId > 0) {
    $sql .= " AND p.category_id = ?";
    $countSql .= " AND p.category_id = ?";
    $types .= 'i';
    $params[] = $categoryId;
}

// 先获取总数
$total = 0;
if ($types !== '') {
    $stmtCount = $conn->prepare($countSql);
    $stmtCount->bind_param($types, ...$params);
    $stmtCount->execute();
    $resCount = $stmtCount->get_result();
    $total = $resCount->fetch_assoc()['total'];
    $stmtCount->close();
} else {
    $resCount = $conn->query($countSql);
    $total = $resCount->fetch_assoc()['total'];
    $resCount->close();
}
$totalPages = ceil($total / $perPage);

$sql .= " ORDER BY p.created_at DESC LIMIT {$perPage} OFFSET {$offset}";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('查询准备失败：' . $conn->error);
}
if ($types !== '') {
    // 绑定可变参数
    $bind = [$stmt, $types];
    foreach ($params as $i => $val) {
        $bind[] = &$params[$i];
    }
    call_user_func_array('mysqli_stmt_bind_param', $bind);
}
if (!$stmt->execute()) {
    die('查询执行失败：' . $stmt->error);
}
$result = $stmt->get_result();
$products = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
$stmt->close();

?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>MarketProject - 商品列表</title>
  <!-- Bootstrap 5 CDN -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background-color: #f7f7f9; }
    .navbar-brand { font-weight: 600; }
    .product-card img { object-fit: cover; height: 180px; }
    .badge-cat { background: #0d6efd10; color: #0d6efd; }
  </style>
</head>
<body>
<?php render_navbar('home'); ?>

<div class="container py-4">
  <!-- 筛选区：搜索 + 类别 -->
  <div class="card mb-4">
    <div class="card-body">
      <form class="row g-3" method="get" action="index.php">
        <div class="col-md-6">
          <label class="form-label">搜索商品</label>
          <input type="text" name="q" class="form-control" placeholder="输入关键词（名称或描述）" value="<?php echo htmlspecialchars($q); ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">按类别筛选</label>
          <select name="category" class="form-select">
            <option value="0">全部类别</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?php echo (int)$c['id']; ?>" <?php echo ($categoryId == (int)$c['id'] ? 'selected' : ''); ?>><?php echo htmlspecialchars($c['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-flex align-items-end">
          <button class="btn btn-primary w-100" type="submit">筛选</button>
        </div>
      </form>
    </div>
  </div>

  <!-- 商品列表（卡片布局） -->
  <div class="row g-4">
    <?php if (empty($products)): ?>
      <div class="col-12">
        <div class="alert alert-info">未找到符合条件的商品。</div>
      </div>
    <?php else: ?>
      <?php foreach ($products as $p): ?>
        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
          <div class="card product-card h-100 shadow-sm">
            <?php if (!empty($p['image_url'])): ?>
              <img src="<?php echo htmlspecialchars($p['image_url']); ?>" class="card-img-top" alt="商品图片">
            <?php else: ?>
              <div class="card-img-top bg-light d-flex align-items-center justify-content-center text-muted" style="height:200px;font-size:0.875rem;">暂无图片</div>
            <?php endif; ?>
            <div class="card-body d-flex flex-column">
              <h5 class="card-title text-truncate" title="<?php echo htmlspecialchars($p['name']); ?>"><?php echo htmlspecialchars($p['name']); ?></h5>
              <div class="mb-2">
                <span class="badge badge-cat">类别：<?php echo htmlspecialchars($p['category_name']); ?></span>
              </div>
              <p class="card-text text-muted" style="min-height: 48px;">卖家：<?php echo htmlspecialchars($p['seller_name']); ?></p>
              <div class="mt-auto d-flex align-items-center justify-content-between">
                <div class="fs-5 text-danger">¥<?php echo number_format((float)$p['price'], 2); ?></div>
                <div class="btn-group">
                  <a class="btn btn-outline-primary" href="product.php?id=<?php echo (int)$p['id']; ?>">详情</a>
                  <form method="post" action="cart.php" class="d-inline">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                    <button class="btn btn-primary" type="submit">加入购物车</button>
                  </form>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if ($totalPages > 1): ?>
  <!-- 分页导航 -->
  <nav class="mt-4">
    <ul class="pagination justify-content-center">
      <?php
        // 构建URL参数
        $urlParams = [];
        if ($q !== '') $urlParams[] = 'q=' . urlencode($q);
        if ($categoryId > 0) $urlParams[] = 'category=' . $categoryId;
        $baseUrl = 'index.php?' . implode('&', $urlParams);
        $separator = empty($urlParams) ? '' : '&';

        // 上一页
        if ($page > 1):
      ?>
        <li class="page-item">
          <a class="page-link" href="<?php echo $baseUrl . $separator . 'page=' . ($page - 1); ?>">上一页</a>
        </li>
      <?php else: ?>
        <li class="page-item disabled">
          <span class="page-link">上一页</span>
        </li>
      <?php endif; ?>

      <?php
        // 页码显示逻辑：显示当前页附近的页码
        $startPage = max(1, $page - 2);
        $endPage = min($totalPages, $page + 2);

        if ($startPage > 1):
      ?>
        <li class="page-item">
          <a class="page-link" href="<?php echo $baseUrl . $separator . 'page=1'; ?>">1</a>
        </li>
        <?php if ($startPage > 2): ?>
          <li class="page-item disabled"><span class="page-link">...</span></li>
        <?php endif; ?>
      <?php endif; ?>

      <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
          <a class="page-link" href="<?php echo $baseUrl . $separator . 'page=' . $i; ?>"><?php echo $i; ?></a>
        </li>
      <?php endfor; ?>

      <?php
        if ($endPage < $totalPages):
          if ($endPage < $totalPages - 1):
      ?>
        <li class="page-item disabled"><span class="page-link">...</span></li>
      <?php endif; ?>
        <li class="page-item">
          <a class="page-link" href="<?php echo $baseUrl . $separator . 'page=' . $totalPages; ?>"><?php echo $totalPages; ?></a>
        </li>
      <?php endif; ?>

      <?php if ($page < $totalPages): ?>
        <li class="page-item">
          <a class="page-link" href="<?php echo $baseUrl . $separator . 'page=' . ($page + 1); ?>">下一页</a>
        </li>
      <?php else: ?>
        <li class="page-item disabled">
          <span class="page-link">下一页</span>
        </li>
      <?php endif; ?>
    </ul>

    <p class="text-center text-muted">
      第 <?php echo $page; ?> / <?php echo $totalPages; ?> 页，共 <?php echo $total; ?> 个商品
    </p>
  </nav>
  <?php endif; ?>
</div>

<footer class="border-top py-4 mt-4">
  <div class="container text-center text-muted">© <?php echo date('Y'); ?> MarketProject</div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
